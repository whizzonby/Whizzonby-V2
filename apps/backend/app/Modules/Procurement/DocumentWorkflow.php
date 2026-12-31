<?php

namespace App\Modules\Procurement;

use App\Modules\Audit\AuditLogger;
use App\Modules\Identity\Approvals\ApprovalDomain;
use App\Modules\Identity\Approvals\ApprovalPolicies;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Permission;
use App\Modules\Procurement\Enums\ScanStatus;
use App\Modules\Procurement\Enums\VersionStatus;
use App\Modules\Procurement\Models\AccessGrant;
use App\Modules\Procurement\Models\DocumentVersion;
use App\Modules\Procurement\Models\ProcurementDocument;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The only way a document version changes status (spec §13).
 *
 *   Draft ─submit─▶ In review ─approve─▶ Approved ─publish─▶ Published ─(new version published)─▶ Superseded
 *     ▲                │                   │                   ├─withdraw─▶ Withdrawn
 *     └──── Returned ◀─┴────── return ─────┘                   └─(expiry date passed)─▶ Expired
 *   Draft, Returned, Approved, Superseded, Withdrawn, Expired ─archive─▶ Archived
 *
 * - Approval is refused while the upload is quarantined (no recorded security review).
 * - Every transition checks a distinct permission, runs in a transaction on a locked row and
 *   appends to the approval history with the file's checksum.
 * - Withdrawal and expiry revoke every access grant for the version immediately.
 */
class DocumentWorkflow
{
    private static int $depth = 0;

    private static bool $systemAuthority = false;

    public static function isTransitioning(): bool
    {
        return self::$depth > 0;
    }

    /**
     * Runs library steps that another, already-authorised workflow implies (capability statement
     * approval generates, submits and approves its PDF version). Permission checks are skipped
     * only inside the callback; the acting user is still recorded in the history.
     *
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    public static function withSystemAuthority(callable $callback): mixed
    {
        $previous = self::$systemAuthority;
        self::$systemAuthority = true;
        try {
            return $callback();
        } finally {
            self::$systemAuthority = $previous;
        }
    }

    public function submit(DocumentVersion $version, User $actor, ?string $note = null): void
    {
        $this->authorise($actor, Permission::DocumentsManage);
        $this->transition($version, $actor, [VersionStatus::Draft, VersionStatus::Returned], VersionStatus::InReview, 'submitted', $note, function (DocumentVersion $v) use ($actor) {
            if ($v->issue_date === null) {
                throw ValidationException::withMessages(['issue_date' => 'Add the issue date before submitting.']);
            }
            if ($v->isExpired()) {
                throw ValidationException::withMessages(['expiry_date' => 'This version has already expired.']);
            }
            $v->submitted_at = now();
            $v->submitted_by = $actor->id;
        });
        if (! self::$systemAuthority) {
            app(ProcurementMessages::class)->approvalRequested($version->loadMissing('document'));
        }
    }

    /** Releases an upload from quarantine, or rejects it (which also returns it if it was in review). */
    public function recordSecurityReview(DocumentVersion $version, User $actor, bool $cleared, string $note): void
    {
        $this->authorise($actor, Permission::DocumentsSecurityReview);
        if (trim($note) === '') {
            throw ValidationException::withMessages(['note' => 'Describe the review you carried out.']);
        }
        // Four-eyes (Sprint 5 §3.6): the uploader may not release their own upload from quarantine.
        $selfNote = $this->policies()->checkApproval(ApprovalDomain::ProcurementDocuments, $actor, [$version->uploaded_by], 'note');
        $note = ApprovalPolicies::joinNotes([$note, $selfNote]) ?? $note;
        $this->run(function () use ($version, $actor, $cleared, $note) {
            $v = $this->lock($version);
            if ($v->scan_status !== ScanStatus::Quarantined) {
                throw ValidationException::withMessages(['scan' => 'This file is not awaiting a security review.']);
            }
            $from = $v->status;
            $v->scan_status = $cleared ? ScanStatus::Cleared : ScanStatus::Rejected;
            $v->security_reviewed_by = $actor->id;
            $v->security_reviewed_at = now();
            $v->security_review_note = $note;
            if (! $cleared && in_array($v->status, [VersionStatus::InReview, VersionStatus::Approved], true)) {
                $v->status = VersionStatus::Returned;
            }
            $v->save();
            $this->history($v, $cleared ? 'security_cleared' : 'security_rejected', $from, $v->status, $actor, $note);
            $version->setRawAttributes($v->getAttributes(), true);
        });
    }

    public function returnForRevision(DocumentVersion $version, User $actor, string $note): void
    {
        if (! $actor->canDo(Permission::DocumentsApprove) && ! $actor->canDo(Permission::DocumentsManage)) {
            throw new AuthorizationException('You are not permitted to return documents for revision.');
        }
        if (trim($note) === '') {
            throw ValidationException::withMessages(['note' => 'Explain what needs to change.']);
        }
        $this->transition($version, $actor, [VersionStatus::InReview, VersionStatus::Approved], VersionStatus::Returned, 'returned', $note, function (DocumentVersion $v) {
            $v->approved_at = null;
            $v->approved_by = null;
        });
    }

    public function approve(DocumentVersion $version, User $actor, ?string $note = null): void
    {
        $this->authorise($actor, Permission::DocumentsApprove);
        // Four-eyes (Sprint 5 §3.6). Steps implied by an already-checked workflow (capability
        // statement approval) are checked by that workflow instead.
        if (! self::$systemAuthority) {
            $note = ApprovalPolicies::joinNotes([$note,
                $this->policies()->checkApproval(ApprovalDomain::ProcurementDocuments, $actor, [$version->uploaded_by, $version->submitted_by])]);
        }
        $this->transition($version, $actor, [VersionStatus::InReview], VersionStatus::Approved, 'approved', $note, function (DocumentVersion $v) use ($actor) {
            $blockers = $this->approvalBlockers($v);
            if ($blockers !== []) {
                throw ValidationException::withMessages(['approval' => $blockers]);
            }
            $v->approved_at = now();
            $v->approved_by = $actor->id;
        });
    }

    /** @return list<string> */
    public function approvalBlockers(DocumentVersion $v): array
    {
        return array_values(array_filter([
            $v->scan_status === ScanStatus::Quarantined ? 'The file is quarantined: a security review must be recorded before approval.' : null,
            $v->scan_status === ScanStatus::Rejected ? 'The file was rejected at security review. Upload a new version.' : null,
            $v->issue_date === null ? 'The issue date is missing.' : null,
            $v->isExpired() ? 'The expiry date has passed.' : null,
            $v->document->is_fixture && app()->isProduction() ? 'Development fixtures can never be approved in production.' : null,
        ]));
    }

    public function publish(DocumentVersion $version, User $actor, ?string $note = null): void
    {
        $this->authorise($actor, Permission::DocumentsPublish);
        if (! self::$systemAuthority) {
            $this->policies()->checkPublication(ApprovalDomain::ProcurementDocuments, $actor, $version->approved_by);
        }
        $this->transition($version, $actor, [VersionStatus::Approved], VersionStatus::Published, 'published', $note, function (DocumentVersion $v) use ($actor) {
            if (! $v->document->isAvailable()) {
                throw ValidationException::withMessages(['document' => 'The document is withdrawn or archived. Reinstate it first.']);
            }
            if ($v->isExpired()) {
                throw ValidationException::withMessages(['expiry_date' => 'This version has expired and can\'t be published.']);
            }
            // The previous published version is superseded, never silently overwritten.
            $previous = DocumentVersion::query()->where('procurement_document_id', $v->procurement_document_id)
                ->where('status', VersionStatus::Published)->whereKeyNot($v->id)->lockForUpdate()->get();
            foreach ($previous as $old) {
                $old->status = VersionStatus::Superseded;
                $old->retired_at = now();
                $old->retirement_reason = "Superseded by version {$v->version_label}.";
                $old->save();
                $this->history($old, 'superseded', VersionStatus::Published, VersionStatus::Superseded, $actor, $old->retirement_reason);
                $this->revokeGrants($old, $actor, 'The document was updated to a new version.');
            }
            $v->published_at = now();
            $v->published_by = $actor->id;
        });
    }

    public function withdraw(DocumentVersion $version, ?User $actor, string $reason): void
    {
        if ($actor === null && ! self::$systemAuthority) {
            throw new AuthorizationException('A withdrawal needs an authorised user.');
        }
        if ($actor !== null) {
            $this->authorise($actor, Permission::DocumentsPublish);
        }
        if (trim($reason) === '') {
            throw ValidationException::withMessages(['reason' => 'Give a reason for the withdrawal.']);
        }
        $this->transition($version, $actor, [VersionStatus::Published, VersionStatus::Approved], VersionStatus::Withdrawn, 'withdrawn', $reason, function (DocumentVersion $v) use ($actor, $reason) {
            $v->retired_at = now();
            $v->retirement_reason = $reason;
            $this->revokeGrants($v, $actor, 'The document version was withdrawn.');
        });
    }

    public function archive(DocumentVersion $version, User $actor, ?string $note = null): void
    {
        $this->authorise($actor, Permission::DocumentsPublish);
        $from = [VersionStatus::Draft, VersionStatus::Returned, VersionStatus::Approved, VersionStatus::Superseded, VersionStatus::Withdrawn, VersionStatus::Expired];
        $this->transition($version, $actor, $from, VersionStatus::Archived, 'archived', $note, function (DocumentVersion $v) use ($actor) {
            $v->retired_at ??= now();
            $this->revokeGrants($v, $actor, 'The document version was archived.');
        });
    }

    /** System transition: a published version whose expiry date has passed. Idempotent. */
    public function expire(DocumentVersion $version): bool
    {
        if ($version->status !== VersionStatus::Published || ! $version->isExpired()) {
            return false;
        }
        $this->run(function () use ($version) {
            $v = $this->lock($version);
            if ($v->status !== VersionStatus::Published) {
                return;
            }
            $v->status = VersionStatus::Expired;
            $v->retired_at = now();
            $v->retirement_reason = 'The expiry date ('.$v->expiry_date?->format('j M Y').') passed.';
            $v->save();
            $this->history($v, 'expired', VersionStatus::Published, VersionStatus::Expired, null, $v->retirement_reason);
            $this->revokeGrants($v, null, 'The document expired.');
        });

        return true;
    }

    /** Withdraws the whole document: it disappears from the library and every grant stops working. */
    public function withdrawDocument(ProcurementDocument $document, User $actor, string $reason): void
    {
        $this->authorise($actor, Permission::DocumentsPublish);
        if (trim($reason) === '') {
            throw ValidationException::withMessages(['reason' => 'Give a reason for the withdrawal.']);
        }
        $this->run(function () use ($document, $actor, $reason) {
            $document->forceFill(['withdrawn_at' => now(), 'withdrawn_by' => $actor->id, 'withdrawal_reason' => $reason])->save();
            foreach ($document->versions()->whereIn('status', [VersionStatus::Published, VersionStatus::Approved])->get() as $v) {
                $from = $v->status;
                $v->status = VersionStatus::Withdrawn;
                $v->retired_at = now();
                $v->retirement_reason = $reason;
                $v->save();
                $this->history($v, 'withdrawn', $from, VersionStatus::Withdrawn, $actor, $reason);
            }
            foreach ($document->versions()->get() as $v) {
                $this->revokeGrants($v, $actor, 'The document was withdrawn.');
            }
        });
    }

    /** Makes a withdrawn document available again. Versions stay withdrawn: a new version must be approved and published. */
    public function reinstateDocument(ProcurementDocument $document, User $actor): void
    {
        $this->authorise($actor, Permission::DocumentsPublish);
        $document->forceFill(['withdrawn_at' => null, 'withdrawn_by' => null, 'withdrawal_reason' => null])->save();
        app(AuditLogger::class)->record('procurement_document.reinstated', $document, 'Document reinstated; a new version must be approved and published.');
    }

    private function revokeGrants(DocumentVersion $version, ?User $actor, string $reason): void
    {
        AccessGrant::query()->where('procurement_document_version_id', $version->id)->whereNull('revoked_at')
            ->each(fn (AccessGrant $g) => $g->revoke($actor, $reason));
    }

    private function authorise(User $actor, Permission $permission): void
    {
        if (self::$systemAuthority) {
            return;
        }
        if (! $actor->canDo($permission)) {
            throw new AuthorizationException('You are not permitted to perform this action.');
        }
    }

    /**
     * @param  list<VersionStatus>  $from
     * @param  callable(DocumentVersion): mixed  $apply
     */
    private function transition(DocumentVersion $version, ?User $actor, array $from, VersionStatus $to, string $action, ?string $note, callable $apply): void
    {
        $this->run(function () use ($version, $actor, $from, $to, $action, $note, $apply) {
            $v = $this->lock($version);
            $current = $v->status;
            if (! in_array($current, $from, true)) {
                throw ValidationException::withMessages(['status' => "This action isn't available while the version is ".$current->label().'.']);
            }
            $apply($v);
            $v->status = $to;
            $v->save();
            $this->history($v, $action, $current, $to, $actor, $note);
            $version->setRawAttributes($v->getAttributes(), true);
        });
    }

    private function lock(DocumentVersion $version): DocumentVersion
    {
        return DocumentVersion::query()->with('document')->lockForUpdate()->findOrFail($version->id);
    }

    private function policies(): ApprovalPolicies
    {
        return app(ApprovalPolicies::class);
    }

    private function history(DocumentVersion $v, string $action, ?VersionStatus $from, VersionStatus $to, ?User $actor, ?string $note): void
    {
        $v->approvals()->create([
            'action' => $action,
            'from_status' => $from?->value,
            'to_status' => $to->value,
            'user_id' => $actor?->id,
            'note' => $note,
            'sha256' => $v->sha256,
        ]);
    }

    private function run(callable $callback): void
    {
        self::$depth++;
        try {
            DB::transaction($callback);
        } finally {
            self::$depth--;
        }
        PublicProcurement::bump();
    }
}

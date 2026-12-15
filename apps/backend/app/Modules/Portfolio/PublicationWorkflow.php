<?php

namespace App\Modules\Portfolio;

use App\Modules\Identity\Models\User;
use App\Modules\Identity\Permission;
use App\Modules\Portfolio\Models\ContentApproval;
use App\Modules\Portfolio\Models\PortfolioRecord;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The only way to move a portfolio record between publication states (spec §32).
 *
 *   Draft ──submit──▶ In Review ──approve──▶ Approved ──publish──▶ Published
 *     ▲                  │                      │                     │
 *     └────return────────┴──────return──────────┘ ◀──unpublish────────┘ (to Approved)
 *   Any ──archive──▶ Archived ──restore──▶ Draft
 *
 * Every transition checks the actor's permission server-side, runs in a transaction on a
 * locked, fresh copy of the record, and writes the approval history. Status changes are also
 * captured by the audit log (Auditable).
 */
class PublicationWorkflow
{
    private static int $depth = 0;

    public static function isTransitioning(): bool
    {
        return self::$depth > 0;
    }

    public function submit(PortfolioRecord $record, User $actor, ?string $note = null): void
    {
        $this->authorise($actor, Permission::PortfolioReview);
        $this->transition($record, $actor, [PublicationStatus::Draft], PublicationStatus::InReview, ContentApproval::SUBMITTED, $note,
            function (PortfolioRecord $r) use ($actor) {
                $r->submitted_at = now();
                $r->submitted_by = $actor->id;
            });
    }

    public function returnForRevision(PortfolioRecord $record, User $actor, string $note): void
    {
        if (! $actor->canDo(Permission::PortfolioReview) && ! $actor->canDo(Permission::PortfolioApprove)) {
            throw new AuthorizationException('You are not permitted to return records for revision.');
        }
        if (trim($note) === '') {
            throw ValidationException::withMessages(['note' => 'Explain what needs to change.']);
        }
        $this->transition($record, $actor, [PublicationStatus::InReview, PublicationStatus::Approved], PublicationStatus::Draft, ContentApproval::RETURNED, $note,
            fn (PortfolioRecord $r) => $this->clearApproval($r));
    }

    public function approve(PortfolioRecord $record, User $actor, ?string $note = null): void
    {
        $this->authorise($actor, Permission::PortfolioApprove);
        $this->transition($record, $actor, [PublicationStatus::InReview], PublicationStatus::Approved, ContentApproval::APPROVED, $note,
            function (PortfolioRecord $r) use ($actor) {
                $blockers = $r->approvalBlockers();
                if ($blockers !== []) {
                    throw ValidationException::withMessages(['approval' => $blockers]);
                }
                $r->approved_at = now();
                $r->approved_by = $actor->id;
                $r->approved_fingerprint = $r->claimsFingerprint();
            });
    }

    public function publish(PortfolioRecord $record, User $actor, ?string $note = null): void
    {
        $this->authorise($actor, Permission::PortfolioPublish);
        $this->transition($record, $actor, [PublicationStatus::Approved], PublicationStatus::Published, ContentApproval::PUBLISHED, $note,
            function (PortfolioRecord $r) {
                if (! $r->approvalIsCurrent()) {
                    throw ValidationException::withMessages(['approval' => 'The claims have changed since they were approved. Submit them for review again.']);
                }
                $blockers = $r->publicationBlockers();
                if ($blockers !== []) {
                    throw ValidationException::withMessages(['publication' => $blockers]);
                }
                $r->published_at = now();
            });
    }

    public function unpublish(PortfolioRecord $record, User $actor, ?string $note = null): void
    {
        $this->authorise($actor, Permission::PortfolioPublish);
        $this->transition($record, $actor, [PublicationStatus::Published], PublicationStatus::Approved, ContentApproval::UNPUBLISHED, $note,
            fn (PortfolioRecord $r) => $r->published_at = null);
    }

    public function archive(PortfolioRecord $record, User $actor, ?string $note = null): void
    {
        $this->authorise($actor, Permission::PortfolioArchive);
        $from = [PublicationStatus::Draft, PublicationStatus::InReview, PublicationStatus::Approved, PublicationStatus::Published];
        $this->transition($record, $actor, $from, PublicationStatus::Archived, ContentApproval::ARCHIVED, $note,
            fn (PortfolioRecord $r) => $r->published_at = null);
    }

    public function restore(PortfolioRecord $record, User $actor, ?string $note = null): void
    {
        $this->authorise($actor, Permission::PortfolioArchive);
        $this->transition($record, $actor, [PublicationStatus::Archived], PublicationStatus::Draft, ContentApproval::RESTORED, $note,
            fn (PortfolioRecord $r) => $this->clearApproval($r));
    }

    /**
     * Called by the system when approved claims change. Unpublishes safely and records why.
     */
    public function resetApproval(PortfolioRecord $record): void
    {
        $this->run(function () use ($record) {
            $from = $record->publication_status;
            $this->clearApproval($record);
            $record->publication_status = PublicationStatus::Draft;
            $record->approval_reset_at = now();
            $record->save();
            $record->approvalHistory()->create([
                'action' => ContentApproval::APPROVAL_RESET,
                'from_status' => $from->value,
                'to_status' => PublicationStatus::Draft->value,
                'user_id' => auth()->id(),
                'note' => 'Material claims changed after approval. The record was unpublished and needs review again.',
                'fingerprint' => $record->claimsFingerprint(),
            ]);
        });
    }

    private function authorise(User $actor, Permission $permission): void
    {
        if (! $actor->canDo($permission)) {
            throw new AuthorizationException('You are not permitted to perform this action.');
        }
    }

    /**
     * @param  list<PublicationStatus>  $from
     * @param  callable(PortfolioRecord): mixed  $apply
     */
    private function transition(PortfolioRecord $record, User $actor, array $from, PublicationStatus $to, string $action, ?string $note, callable $apply): void
    {
        $this->run(function () use ($record, $actor, $from, $to, $action, $note, $apply) {
            $fresh = $record->newQuery()->withoutGlobalScopes()->lockForUpdate()->findOrFail($record->getKey());
            $current = $fresh->publication_status;
            if (! in_array($current, $from, true)) {
                throw ValidationException::withMessages(['status' => "This action isn't available while the record is ".$current->label().'.']);
            }
            $apply($fresh);
            $fresh->publication_status = $to;
            $fresh->save();
            $fresh->approvalHistory()->create([
                'action' => $action,
                'from_status' => $current->value,
                'to_status' => $to->value,
                'user_id' => $actor->id,
                'note' => $note,
                'fingerprint' => $fresh->claimsFingerprint(),
            ]);
            $record->setRawAttributes($fresh->getAttributes(), true);
        });
    }

    private function clearApproval(PortfolioRecord $record): void
    {
        $record->approved_at = null;
        $record->approved_by = null;
        $record->approved_fingerprint = null;
        $record->published_at = null;
    }

    private function run(callable $callback): void
    {
        self::$depth++;
        try {
            DB::transaction($callback);
        } finally {
            self::$depth--;
        }
    }
}

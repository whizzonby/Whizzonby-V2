<?php

namespace App\Modules\Commercial;

use App\Modules\Audit\AuditLogger;
use App\Modules\Commercial\Enums\CommercialDocumentType;
use App\Modules\Commercial\Enums\ProposalStatus;
use App\Modules\Commercial\Models\CommercialDocument;
use App\Modules\Commercial\Models\Proposal;
use App\Modules\Commercial\Models\ProposalVersion;
use App\Modules\Identity\Approvals\ApprovalDomain;
use App\Modules\Identity\Approvals\ApprovalPolicies;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Permission;
use App\Modules\Notifications\NotificationCentre;
use App\Modules\Notifications\NotificationType;
use App\Modules\Procurement\DeadlineSync;
use App\Modules\Procurement\Enums\DeadlineKind;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Proposal lifecycle (spec §23):
 *
 *   Draft ─submit for review─▶ In review ─approve─▶ Approved ─record submission─▶ Submitted ─▶ Under negotiation
 *     ▲            │                                   │                              │              │
 *     └─ Returned ◀┘ (return)                          └──────────────── revise ──────┴──────────────┘ → Draft (new version)
 *   Submitted / Under negotiation ─▶ Accepted (evidence) | Rejected (reason);  any open ─withdraw─▶ Withdrawn;  validity passed ─▶ Expired
 *
 * - Approval freezes the working copy into an immutable ProposalVersion with its PDF; a material
 *   change afterwards requires "revise" and a fresh approval. Submitted versions are never overwritten.
 * - Four-eyes (ApprovalPolicies, Proposals domain): the preparer and the person who submitted
 *   for review are the authors. Self-approval is recorded when the policy is off.
 * - Submission, acceptance and rejection record facts that happened outside the platform, so
 *   they need evidence or a reason. Nothing is sent externally and no contract is created.
 */
class ProposalWorkflow
{
    private static int $depth = 0;

    public function __construct(
        private readonly CommercialPdf $pdf,
        private readonly CommercialDocuments $documents,
        private readonly ApprovalPolicies $policies,
    ) {}

    public static function isTransitioning(): bool
    {
        return self::$depth > 0;
    }

    /** Watermarked preview of the working copy, never stored. */
    public function preview(Proposal $p, User $actor): string
    {
        if (! $actor->canDo(Permission::ProposalsView)) {
            throw new AuthorizationException('You are not permitted to preview proposals.');
        }
        $built = $this->pdf->proposalSnapshot($p, 'Draft', now()->format('j F Y'));

        return $this->pdf->renderProposal($built['snapshot'], true, $built['blockers']);
    }

    /** @return list<string> */
    public function blockers(Proposal $p): array
    {
        return $this->pdf->proposalSnapshot($p, 'check', now()->format('j F Y'))['blockers'];
    }

    public function submitForReview(Proposal $p, User $actor, ?string $note = null): void
    {
        $this->authorise($actor, Permission::ProposalsManage);
        $blockers = $this->blockers($p);
        if ($blockers !== []) {
            throw ValidationException::withMessages(['proposal' => $blockers]);
        }
        $this->transition($p, $actor, [ProposalStatus::Draft, ProposalStatus::Returned], ProposalStatus::InReview, 'submitted_for_review', $note,
            fn (Proposal $x) => $x->submitted_for_review_by = $actor->id);
        $approvers = User::query()->active()->get()->filter(fn (User $u) => $u->canDo(Permission::ProposalsApprove) && $u->id !== $actor->id);
        app(NotificationCentre::class)->send($approvers, NotificationType::ProposalReview, "Proposal awaiting review: {$p->reference}", $p->title,
            NotificationCentre::adminUrl("commercial/proposals/{$p->id}/edit"), "proposal:{$p->id}:review:".($p->versions()->max('version_number') + 1));
    }

    public function returnForRevision(Proposal $p, User $actor, string $note): void
    {
        $this->authorise($actor, Permission::ProposalsApprove);
        if (blank($note)) {
            throw ValidationException::withMessages(['note' => 'Explain what needs to change.']);
        }
        $this->transition($p, $actor, [ProposalStatus::InReview], ProposalStatus::Returned, 'returned', $note);
    }

    public function approve(Proposal $p, User $actor, ?string $note = null): ProposalVersion
    {
        $this->authorise($actor, Permission::ProposalsApprove);
        if ($p->status !== ProposalStatus::InReview) {
            throw ValidationException::withMessages(['status' => 'Only proposals in review can be approved.']);
        }
        $selfNote = $this->policies->checkApproval(ApprovalDomain::Proposals, $actor, [$p->content_updated_by, $p->submitted_for_review_by]);
        $number = (int) $p->versions()->max('version_number') + 1;
        $issueDate = now()->format('j F Y');
        $built = $this->pdf->proposalSnapshot($p, (string) $number, $issueDate);
        if ($built['blockers'] !== []) {
            throw ValidationException::withMessages(['approval' => $built['blockers']]);
        }
        $bytes = $this->pdf->renderProposal($built['snapshot'], false);
        $fullNote = ApprovalPolicies::joinNotes([$note, $selfNote]);

        $version = DB::transaction(function () use ($p, $actor, $number, $built, $bytes, $fullNote) {
            $document = CommercialDocument::query()->where('proposal_id', $p->id)->where('document_type', CommercialDocumentType::Proposal)->first();
            if ($document === null) {
                $document = new CommercialDocument;
                $document->fill(['title' => "Proposal {$p->reference}: {$p->title}", 'document_type' => CommercialDocumentType::Proposal,
                    'organisation_id' => $p->organisation_id, 'commercial_opportunity_id' => $p->commercial_opportunity_id,
                    'proposal_id' => $p->id, 'is_confidential' => true, 'owner_id' => $p->responsible_id]);
                $document->forceFill(['is_fixture' => $p->is_fixture])->save();
            }
            $docVersion = $this->documents->storeGenerated($document, $bytes, "{$p->reference}-v{$number}.pdf", "Approved proposal version {$number}", $actor);
            $json = json_encode($built['snapshot'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}';
            $v = new ProposalVersion;
            $v->forceFill([
                'proposal_id' => $p->id,
                'version_number' => $number,
                'snapshot' => $built['snapshot'],
                'snapshot_sha256' => hash('sha256', $json),
                'change_summary' => $p->change_summary,
                'prepared_by' => $p->content_updated_by,
                'approved_by' => $actor->id,
                'approved_at' => now(),
                'approval_note' => $fullNote ? mb_substr($fullNote, 0, 500) : null,
                'commercial_document_version_id' => $docVersion->id,
            ])->save();
            $this->transition($p, $actor, [ProposalStatus::InReview], ProposalStatus::Approved, 'approved', $fullNote, null, $v->id);

            return $v;
        });
        $this->syncValidity($p);
        app(AuditLogger::class)->record('proposal.approved', $p, ApprovalPolicies::joinNotes(["Version {$number} approved.", $selfNote]));
        if ($p->responsible !== null && $p->responsible_id !== $actor->id) {
            app(NotificationCentre::class)->send([$p->responsible], NotificationType::ProposalApproved, "Proposal approved: {$p->reference}",
                "Version {$number} of {$p->title}", NotificationCentre::adminUrl("commercial/proposals/{$p->id}/edit"), "proposal:{$p->id}:approved:{$number}");
        }

        return $version;
    }

    /** Records that the approved version was submitted to the client (outside the platform). */
    public function recordSubmission(Proposal $p, User $actor, string $evidence): void
    {
        $this->authorise($actor, Permission::ProposalsSubmit);
        if (mb_strlen(trim($evidence)) < 5) {
            throw ValidationException::withMessages(['evidence' => 'Record how and when it was submitted (e.g. "Emailed to the buyer\'s portal, 12 Jan, receipt ID …").']);
        }
        $latest = $p->currentVersion;
        $this->policies->checkPublication(ApprovalDomain::Proposals, $actor, $latest?->approved_by, 'evidence');
        $this->transition($p, $actor, [ProposalStatus::Approved], ProposalStatus::Submitted, 'submitted', $evidence, function (Proposal $x) use ($actor, $evidence) {
            $x->submitted_at = now();
            $x->forceFill(['submission_recorded_by' => $actor->id, 'submission_evidence' => $evidence]);
        }, $latest?->id);
    }

    public function startNegotiation(Proposal $p, User $actor, ?string $note = null): void
    {
        $this->authorise($actor, Permission::ProposalsSubmit);
        $this->transition($p, $actor, [ProposalStatus::Submitted], ProposalStatus::UnderNegotiation, 'negotiation_started', $note);
    }

    /** Acceptance is recorded with evidence. It never creates or signs a contract (spec §23). */
    public function recordAcceptance(Proposal $p, User $actor, string $evidence): void
    {
        $this->authorise($actor, Permission::ProposalsSubmit);
        if (mb_strlen(trim($evidence)) < 5) {
            throw ValidationException::withMessages(['evidence' => 'Record the written acceptance (who, when, reference).']);
        }
        $this->transition($p, $actor, [ProposalStatus::Submitted, ProposalStatus::UnderNegotiation], ProposalStatus::Accepted, 'accepted', $evidence,
            function (Proposal $x) use ($evidence) {
                $x->accepted_at = now();
                $x->acceptance_evidence = $evidence;
            });
    }

    public function recordRejection(Proposal $p, User $actor, string $reason): void
    {
        $this->authorise($actor, Permission::ProposalsSubmit);
        $this->requireText($reason, 'reason', 'Record the reason or feedback given.');
        $this->transition($p, $actor, [ProposalStatus::Submitted, ProposalStatus::UnderNegotiation], ProposalStatus::Rejected, 'rejected', $reason,
            fn (Proposal $x) => $x->close_reason = $reason);
    }

    public function withdraw(Proposal $p, User $actor, string $reason): void
    {
        $this->authorise($actor, Permission::ProposalsSubmit);
        $this->requireText($reason, 'reason', 'Give the reason for withdrawing.');
        $this->transition($p, $actor, [ProposalStatus::Draft, ProposalStatus::Returned, ProposalStatus::InReview, ProposalStatus::Approved,
            ProposalStatus::Submitted, ProposalStatus::UnderNegotiation], ProposalStatus::Withdrawn, 'withdrawn', $reason,
            fn (Proposal $x) => $x->close_reason = $reason);
        $this->syncValidity($p);
    }

    /** Starts a new version. Approved and submitted versions stay as they were. */
    public function revise(Proposal $p, User $actor, string $changeSummary): void
    {
        $this->authorise($actor, Permission::ProposalsManage);
        $this->requireText($changeSummary, 'change_summary', 'Summarise what will change in the new version.');
        $this->transition($p, $actor, [ProposalStatus::Approved, ProposalStatus::Submitted, ProposalStatus::UnderNegotiation], ProposalStatus::Draft,
            'revision_started', $changeSummary, function (Proposal $x) use ($changeSummary, $actor) {
                $x->change_summary = $changeSummary;
                $x->submitted_for_review_by = null;
                $x->content_updated_by = $actor->id;
            });
    }

    /** Marks proposals whose validity date has passed (scheduler). @return int */
    public function expireOverdue(): int
    {
        $count = 0;
        Proposal::query()->whereIn('status', [ProposalStatus::Approved->value, ProposalStatus::Submitted->value, ProposalStatus::UnderNegotiation->value])
            ->whereNotNull('validity_on')->whereDate('validity_on', '<', today())->each(function (Proposal $p) use (&$count) {
                $this->transition($p, null, [ProposalStatus::Approved, ProposalStatus::Submitted, ProposalStatus::UnderNegotiation],
                    ProposalStatus::Expired, 'expired', 'The validity date passed.');
                $count++;
            });

        return $count;
    }

    public function syncValidity(Proposal $p): void
    {
        $deadlines = app(DeadlineSync::class);
        $deadlines->sync($p, DeadlineKind::ProposalExpiry, $deadlines->dueAtNine($p->validity_on), 'Europe/London',
            "Proposal validity ends: {$p->reference}", $p->responsible_id, cancel: ! $p->reminderIsActive(), offsets: ['14d', '3d']);
    }

    private function transition(Proposal $p, ?User $actor, array $from, ProposalStatus $to, string $action, ?string $note, ?callable $apply = null, ?int $versionId = null): void
    {
        DB::transaction(function () use ($p, $actor, $from, $to, $action, $note, $apply, $versionId) {
            /** @var Proposal $locked */
            $locked = Proposal::query()->lockForUpdate()->findOrFail($p->id);
            if (! in_array($locked->status, $from, true)) {
                throw ValidationException::withMessages(['status' => "This action isn't available while the proposal is {$locked->status->label()}."]);
            }
            $previous = $locked->status;
            self::$depth++;
            try {
                if ($apply) {
                    $apply($locked);
                }
                $locked->status = $to;
                $locked->saveQuietly();
                $locked->events()->create(['proposal_version_id' => $versionId ?? $locked->currentVersion?->id, 'action' => $action,
                    'from_status' => $previous->value, 'to_status' => $to->value, 'user_id' => $actor?->id, 'note' => $note ? mb_substr($note, 0, 1000) : null]);
            } finally {
                self::$depth--;
            }
            $p->setRawAttributes($locked->getAttributes(), true);
        });
        if (in_array($to, [ProposalStatus::Approved, ProposalStatus::Submitted, ProposalStatus::Accepted, ProposalStatus::Rejected, ProposalStatus::Withdrawn], true)) {
            app(AuditLogger::class)->record("proposal.{$action}", $p, $note ? mb_substr($note, 0, 200) : null);
        }
    }

    private function requireText(?string $value, string $field, string $message): void
    {
        if (blank($value)) {
            throw ValidationException::withMessages([$field => $message]);
        }
    }

    private function authorise(User $actor, Permission $permission): void
    {
        if (! $actor->canDo($permission)) {
            throw new AuthorizationException('You are not permitted to perform this action.');
        }
    }
}

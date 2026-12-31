<?php

namespace App\Modules\BusinessDevelopment;

use App\Modules\Audit\AuditLogger;
use App\Modules\BusinessDevelopment\Enums\PartnershipStatus;
use App\Modules\BusinessDevelopment\Enums\RelationshipType;
use App\Modules\BusinessDevelopment\Models\Partnership;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Permission;
use App\Modules\Procurement\DeadlineSync;
use App\Modules\Procurement\Enums\DeadlineKind;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;

/**
 * Partnership status changes (spec §21). Moving to Active needs partnerships.approve and written
 * evidence (e.g. a signed partnership agreement or documented mutual agreement); the approver and
 * date are recorded. No partner logo or public claim is created by any of this.
 */
class PartnershipWorkflow
{
    public function __construct(private readonly DeadlineSync $deadlines) {}

    public function move(Partnership $p, User $actor, PartnershipStatus $to, ?string $note = null): void
    {
        if ($to === PartnershipStatus::Active) {
            throw ValidationException::withMessages(['status' => 'Use "Approve as active" to activate a partnership: it needs evidence and approval.']);
        }
        $this->authorise($actor, Permission::PartnershipsManage);
        $from = $p->status;
        $p->forceFill(['status' => $to])->save();
        $this->syncReview($p);
        app(AuditLogger::class)->record('partnership.status_changed', $p, "{$from->label()} → {$to->label()}".($note ? ": {$note}" : ''));
    }

    public function activate(Partnership $p, User $actor, string $evidence): void
    {
        $this->authorise($actor, Permission::PartnershipsApprove);
        if (mb_strlen(trim($evidence)) < 10) {
            throw ValidationException::withMessages(['evidence' => 'Describe the evidence for the partnership (agreement, date, signatories or written confirmation).']);
        }
        $p->forceFill(['status' => PartnershipStatus::Active, 'approval_evidence' => $evidence, 'approved_by' => $actor->id, 'approved_at' => now()])->save();
        $p->organisation->syncRelationshipTypes([...$p->organisation->relationshipTypes(), RelationshipType::Partner]);
        $this->syncReview($p);
        app(AuditLogger::class)->record('partnership.activated', $p, 'Approved as active');
    }

    public function syncReview(Partnership $p): void
    {
        $closed = in_array($p->status, [PartnershipStatus::Declined, PartnershipStatus::Inactive], true);
        $this->deadlines->sync($p, DeadlineKind::PartnershipReview, $this->deadlines->dueAtNine($p->review_on), 'Europe/London',
            "Partnership review: {$p->organisation->name}", $p->owner_id, cancel: $closed);
    }

    private function authorise(User $actor, Permission $permission): void
    {
        if (! $actor->canDo($permission)) {
            throw new AuthorizationException('You are not permitted to perform this action.');
        }
    }
}

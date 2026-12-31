<?php

namespace App\Modules\BusinessDevelopment;

use App\Modules\Audit\AuditLogger;
use App\Modules\BusinessDevelopment\Enums\CheckOutcome;
use App\Modules\BusinessDevelopment\Enums\PipelineStage;
use App\Modules\BusinessDevelopment\Enums\QualificationCriterion;
use App\Modules\BusinessDevelopment\Models\CommercialOpportunity;
use App\Modules\BusinessDevelopment\Models\QualificationItem;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Permission;
use App\Modules\Notifications\NotificationCentre;
use App\Modules\Notifications\NotificationType;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Sales pipeline rules (spec §13–§16).
 *
 * - Every stage change is recorded with the user and reason.
 * - Closed lost and Withdrawn need a reason; Closed won needs commercial evidence (an executed
 *   contract or a written description of the award) and crm.opportunities.close.
 * - Nothing moves automatically: sending a proposal never closes an opportunity as won.
 * - Qualification is a separate, authorised decision; the checklist informs it, never decides it.
 * - A closed opportunity can be reopened only by someone allowed to close, with a reason.
 */
class PipelineWorkflow
{
    private static int $depth = 0;

    public static function isTransitioning(): bool
    {
        return self::$depth > 0;
    }

    /**
     * Creates an opportunity with its initial history and checklist.
     *
     * @param  array<string,mixed>  $attributes  fillable fields
     * @param  array<string,mixed>  $links  lead_id, enquiry_id, procurement_opportunity_id
     * @param  list<int>  $serviceIds
     */
    public function create(User $actor, array $attributes, array $links = [], array $serviceIds = []): CommercialOpportunity
    {
        $this->authorise($actor, Permission::CrmOpportunitiesManage);

        return DB::transaction(function () use ($actor, $attributes, $links, $serviceIds) {
            $o = new CommercialOpportunity;
            $o->fill($attributes);
            $o->forceFill(array_intersect_key($links, array_flip(['lead_id', 'enquiry_id', 'procurement_opportunity_id', 'is_fixture', 'marketing_campaign_id', 'channel'])));
            $o->stage = PipelineStage::New;
            $o->save();
            $o->services()->sync($serviceIds);
            $o->stageHistory()->create(['from_stage' => null, 'to_stage' => PipelineStage::New, 'user_id' => $actor->id, 'reason' => 'Opportunity created']);
            foreach (QualificationCriterion::cases() as $i => $criterion) {
                $item = new QualificationItem;
                $item->forceFill(['commercial_opportunity_id' => $o->id, 'criterion' => $criterion, 'outcome' => CheckOutcome::Unknown, 'sort_order' => $i])->save();
            }
            if ($o->assigned_to !== null && $o->assigned_to !== $actor->id) {
                $this->notifyAssignment($o);
            }

            return $o;
        });
    }

    /** @return list<PipelineStage> */
    public function allowedStages(CommercialOpportunity $o): array
    {
        if ($o->stage->isClosed()) {
            return [];
        }

        return array_values(array_filter(PipelineStage::cases(), fn (PipelineStage $s) => $s !== $o->stage));
    }

    /**
     * Moves an open opportunity to another stage.
     *
     * @param  ?string  $evidence  required for Closed won
     */
    public function move(CommercialOpportunity $o, User $actor, PipelineStage $to, ?string $reason = null, ?string $evidence = null): void
    {
        $this->authorise($actor, $to->isClosed() ? Permission::CrmOpportunitiesClose : Permission::CrmOpportunitiesManage);
        if ($o->stage->isClosed()) {
            throw ValidationException::withMessages(['stage' => 'This opportunity is closed. Reopen it first.']);
        }
        if ($to === $o->stage) {
            throw ValidationException::withMessages(['stage' => 'The opportunity is already at that stage.']);
        }
        if ($to->requiresReason() && blank($reason)) {
            throw ValidationException::withMessages(['reason' => "Give the reason for marking this opportunity {$to->label()}."]);
        }
        if ($to === PipelineStage::ClosedWon && blank($evidence) && ! $this->hasExecutedContract($o)) {
            throw ValidationException::withMessages(['evidence' => 'Closed won needs commercial evidence: record the executed contract, or describe the written award (who, when, reference).']);
        }

        $this->transition($o, $actor, $to, $reason, function (CommercialOpportunity $x) use ($to, $reason, $evidence, $actor) {
            if ($to->isClosed()) {
                $x->closed_at = now();
                $x->closed_by = $actor->id;
                $x->close_reason = $reason;
                $x->won_evidence = $to === PipelineStage::ClosedWon ? ($evidence ?: 'Executed contract recorded in the contract register.') : null;
            }
        });
        if ($to->isClosed()) {
            app(AuditLogger::class)->record('opportunity.closed', $o, "{$o->reference} closed: {$to->label()}");
        }
    }

    public function reopen(CommercialOpportunity $o, User $actor, string $reason): void
    {
        $this->authorise($actor, Permission::CrmOpportunitiesClose);
        if (! $o->stage->isClosed()) {
            throw ValidationException::withMessages(['stage' => 'Only closed opportunities can be reopened.']);
        }
        if (blank($reason)) {
            throw ValidationException::withMessages(['reason' => 'Give the reason for reopening.']);
        }
        $this->transition($o, $actor, PipelineStage::Qualification, "Reopened: {$reason}", function (CommercialOpportunity $x) {
            $x->closed_at = null;
            $x->closed_by = null;
            $x->close_reason = null;
            $x->won_evidence = null;
        });
        app(AuditLogger::class)->record('opportunity.reopened', $o, $reason);
    }

    /**
     * Records the final qualification decision (spec §16). The decision is the authorised user's;
     * unknown or unmet criteria stay visible and are listed in the note when qualifying anyway.
     */
    public function decideQualification(CommercialOpportunity $o, User $actor, bool $qualified, string $note): void
    {
        $this->authorise($actor, Permission::CrmOpportunitiesQualify);
        if (blank($note)) {
            throw ValidationException::withMessages(['note' => 'Record the basis for the qualification decision.']);
        }
        $open = $o->qualificationItems()->whereIn('outcome', [CheckOutcome::NotMet->value, CheckOutcome::Unknown->value])->get()
            ->map(fn ($i) => $i->criterion->label().' ('.$i->outcome->label().')')->all();
        $full = $qualified && $open !== [] ? $note.' Outstanding at decision: '.implode('; ', $open).'.' : $note;

        self::$depth++;
        try {
            $o->forceFill([
                'qualification_decision' => $qualified ? 'qualified' : 'not_qualified',
                'qualification_note' => mb_substr($full, 0, 1000),
                'qualified_by' => $actor->id,
                'qualified_at' => now(),
            ])->save();
        } finally {
            self::$depth--;
        }
        app(AuditLogger::class)->record('opportunity.qualification_decided', $o, $qualified ? 'Qualified' : 'Not qualified');
    }

    public function assign(CommercialOpportunity $o, User $actor, ?User $assignee): void
    {
        $this->authorise($actor, Permission::CrmOpportunitiesAssign);
        if ($assignee !== null && (! $assignee->is_active || ! $assignee->canDo(Permission::CrmOpportunitiesView))) {
            throw ValidationException::withMessages(['assigned_to' => 'That user cannot be assigned opportunities.']);
        }
        $o->forceFill(['assigned_to' => $assignee?->id])->save();
        if ($assignee !== null && $assignee->id !== $actor->id) {
            $this->notifyAssignment($o);
        }
    }

    private function notifyAssignment(CommercialOpportunity $o): void
    {
        $o->loadMissing('assignee');
        if ($o->assignee === null) {
            return;
        }
        app(NotificationCentre::class)->send([$o->assignee], NotificationType::OpportunityAssigned,
            "Opportunity assigned: {$o->reference}", $o->title,
            NotificationCentre::adminUrl("business-development/opportunities/{$o->id}"), "opportunity:{$o->id}:assigned:{$o->assigned_to}");
    }

    private function hasExecutedContract(CommercialOpportunity $o): bool
    {
        // Read through the commercial module's table without depending on its classes (no cycle).
        return DB::table('contracts')->where('commercial_opportunity_id', $o->id)
            ->whereIn('status', ['executed', 'active', 'completed'])->exists();
    }

    private function transition(CommercialOpportunity $o, User $actor, PipelineStage $to, ?string $reason, callable $apply): void
    {
        DB::transaction(function () use ($o, $actor, $to, $reason, $apply) {
            /** @var CommercialOpportunity $locked */
            $locked = CommercialOpportunity::query()->lockForUpdate()->findOrFail($o->id);
            $from = $locked->stage;
            self::$depth++;
            try {
                $apply($locked);
                $locked->stage = $to;
                $locked->save();
            } finally {
                self::$depth--;
            }
            $locked->stageHistory()->create(['from_stage' => $from, 'to_stage' => $to, 'user_id' => $actor->id, 'reason' => $reason]);
            $o->setRawAttributes($locked->getAttributes(), true);
        });
    }

    private function authorise(User $actor, Permission $permission): void
    {
        if (! $actor->canDo($permission)) {
            throw new AuthorizationException('You are not permitted to perform this action.');
        }
    }
}

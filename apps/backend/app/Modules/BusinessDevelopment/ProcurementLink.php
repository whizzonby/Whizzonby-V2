<?php

namespace App\Modules\BusinessDevelopment;

use App\Modules\Audit\AuditLogger;
use App\Modules\BusinessDevelopment\Enums\OpportunityType;
use App\Modules\BusinessDevelopment\Enums\PipelineStage;
use App\Modules\BusinessDevelopment\Models\CommercialOpportunity;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Permission;
use App\Modules\Procurement\Models\Opportunity as Tender;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Connects Sprint 4 tenders with the sales pipeline (spec §15, ADR-042).
 *
 * - A tender can have at most one linked commercial opportunity (unique key). Linking is
 *   idempotent and needs a recorded **go** decision, which stays a separate authorised action
 *   in the procurement workflow.
 * - Ownership of money: the commercial opportunity owns estimated value, probability and close
 *   date for forecasting and reports. The tender's value is the buyer's published figure, shown
 *   for reference only and never added to pipeline totals, so nothing is counted twice.
 * - Stage mapping (suggested, never applied automatically):
 *     tender Preparing response → Proposal preparation; Submitted/Clarification → Proposal submitted;
 *     Awarded → (person records) Closed won with the award as evidence; Unsuccessful → Closed lost;
 *     Withdrawn → Withdrawn. Tender status and pipeline stage are changed by people, separately.
 */
class ProcurementLink
{
    public const STAGE_FOR_TENDER = [
        'preparing_response' => 'proposal_preparation',
        'submitted' => 'proposal_submitted',
        'clarification' => 'proposal_submitted',
        'awarded' => 'closed_won',
        'unsuccessful' => 'closed_lost',
        'withdrawn' => 'withdrawn',
    ];

    public function linkedOpportunity(Tender $tender): ?CommercialOpportunity
    {
        return CommercialOpportunity::query()->where('procurement_opportunity_id', $tender->id)->first();
    }

    public function link(Tender $tender, User $actor): CommercialOpportunity
    {
        if (! $actor->canDo(Permission::OpportunitiesManage) || ! $actor->canDo(Permission::CrmOpportunitiesManage)) {
            throw new AuthorizationException('Linking a tender to the sales pipeline needs both tender and opportunity permissions.');
        }

        return DB::transaction(function () use ($tender, $actor) {
            /** @var Tender $t */
            $t = Tender::query()->lockForUpdate()->findOrFail($tender->id);
            $existing = $this->linkedOpportunity($t);
            if ($existing !== null) {
                return $existing;
            }
            if ($t->decision !== 'go') {
                throw ValidationException::withMessages(['decision' => 'Record a go decision on the tender before linking it to the sales pipeline.']);
            }
            $o = app(PipelineWorkflow::class)->create($actor, [
                'title' => $t->title,
                'organisation_id' => $t->organisation_id,
                'contact_id' => $t->contact_id,
                'opportunity_type' => OpportunityType::Procurement->value,
                'description' => $t->description,
                'expected_decision_on' => $t->expected_award_date,
                'assigned_to' => $t->responsible_user_id,
            ], ['procurement_opportunity_id' => $t->id, 'enquiry_id' => $t->enquiry_id], $t->services()->pluck('services.id')->all());
            app(AuditLogger::class)->record('procurement.linked_to_pipeline', $t, "Linked to opportunity {$o->reference}");

            return $o;
        });
    }

    /** The pipeline stage the tender status suggests, for display next to the current stage. */
    public function suggestedStage(Tender $tender): ?PipelineStage
    {
        $s = self::STAGE_FOR_TENDER[$tender->status->value] ?? null;

        return $s ? PipelineStage::from($s) : null;
    }
}

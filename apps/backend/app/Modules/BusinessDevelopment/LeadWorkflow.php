<?php

namespace App\Modules\BusinessDevelopment;

use App\Modules\Audit\AuditLogger;
use App\Modules\BusinessDevelopment\Enums\LeadStatus;
use App\Modules\BusinessDevelopment\Enums\OpportunityType;
use App\Modules\BusinessDevelopment\Models\CommercialOpportunity;
use App\Modules\BusinessDevelopment\Models\Lead;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Permission;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The only way a lead's status changes (spec §11).
 *
 *   New → Contacted → Qualifying → Qualified ─convert─▶ Converted
 *    └──────────┴──────────┴───────────┴─▶ Disqualified (reason required)
 *   Any open or disqualified lead ─▶ Archived;  Disqualified/Archived ─reopen─▶ Qualifying
 *
 * Conversion is transactional and idempotent: a lead converts once, into one opportunity.
 */
class LeadWorkflow
{
    private static int $depth = 0;

    private const MOVES = [
        'new' => ['contacted', 'qualifying', 'disqualified', 'archived'],
        'contacted' => ['qualifying', 'disqualified', 'archived'],
        'qualifying' => ['qualified', 'disqualified', 'archived'],
        'qualified' => ['qualifying', 'disqualified', 'archived'],
        'disqualified' => ['qualifying', 'archived'],
        'archived' => ['qualifying'],
        'converted' => [],
    ];

    public static function isTransitioning(): bool
    {
        return self::$depth > 0;
    }

    /** @return list<LeadStatus> statuses reachable by a manual move (conversion is separate) */
    public function allowedMoves(Lead $lead): array
    {
        return array_map(fn (string $s) => LeadStatus::from($s), self::MOVES[$lead->status->value]);
    }

    public function move(Lead $lead, User $actor, LeadStatus $to, ?string $note = null): void
    {
        $this->authorise($actor, Permission::CrmLeadsManage);
        if (! in_array($to, $this->allowedMoves($lead), true)) {
            throw ValidationException::withMessages(['status' => "A {$lead->status->label()} lead can't be moved to {$to->label()}."]);
        }
        if ($to === LeadStatus::Disqualified && blank($note)) {
            throw ValidationException::withMessages(['note' => 'Give the reason for disqualifying this lead.']);
        }
        $this->transition($lead, $actor, $to, $note, function (Lead $l) use ($to, $note) {
            $l->disqualification_reason = $to === LeadStatus::Disqualified ? $note : $l->disqualification_reason;
        });
    }

    /** Records the initial status of a new lead. */
    public function recordCreated(Lead $lead, ?User $actor, ?string $note = null): void
    {
        $lead->statusHistory()->create(['from_status' => null, 'to_status' => $lead->status, 'user_id' => $actor?->id, 'note' => $note]);
    }

    /**
     * Converts a qualified lead into a commercial opportunity. Repeating the call returns the
     * opportunity created the first time.
     *
     * @param  array<string,mixed>  $attributes  opportunity fields (title, opportunity_type, estimated_value, …)
     */
    public function convert(Lead $lead, User $actor, array $attributes = []): CommercialOpportunity
    {
        $this->authorise($actor, Permission::CrmLeadsConvert);
        if (! $actor->canDo(Permission::CrmOpportunitiesManage)) {
            throw new AuthorizationException('You are not permitted to create opportunities.');
        }

        return DB::transaction(function () use ($lead, $actor, $attributes) {
            /** @var Lead $locked */
            $locked = Lead::query()->lockForUpdate()->findOrFail($lead->id);
            if ($locked->converted_opportunity_id !== null) {
                return CommercialOpportunity::query()->findOrFail($locked->converted_opportunity_id);
            }
            if ($locked->status !== LeadStatus::Qualified) {
                throw ValidationException::withMessages(['status' => 'Only qualified leads can be converted. Qualify the lead first.']);
            }

            $opportunity = app(PipelineWorkflow::class)->create($actor, $attributes + [
                'title' => $locked->title,
                'organisation_id' => $locked->organisation_id,
                'contact_id' => $locked->contact_id,
                'opportunity_type' => OpportunityType::DirectEngagement->value,
                'description' => $locked->description,
                'estimated_value' => $locked->estimated_value,
                'currency' => $locked->currency,
                'assigned_to' => $locked->assigned_to,
                'priority' => $locked->priority->value,
            ], ['lead_id' => $locked->id, 'enquiry_id' => $locked->enquiry_id, 'marketing_campaign_id' => $locked->marketing_campaign_id, 'channel' => $locked->channel], $locked->services()->pluck('services.id')->all());

            $this->transition($locked, $actor, LeadStatus::Converted, "Converted to opportunity {$opportunity->reference}", function (Lead $l) use ($opportunity) {
                $l->converted_at = now();
                $l->converted_opportunity_id = $opportunity->id;
            });
            $lead->setRawAttributes($locked->getAttributes(), true);
            app(AuditLogger::class)->record('lead.converted', $locked, "Converted to opportunity {$opportunity->reference}");

            return $opportunity;
        });
    }

    private function transition(Lead $lead, User $actor, LeadStatus $to, ?string $note, ?callable $apply = null): void
    {
        $from = $lead->status;
        self::$depth++;
        try {
            if ($apply) {
                $apply($lead);
            }
            $lead->status = $to;
            $lead->save();
            $lead->statusHistory()->create(['from_status' => $from, 'to_status' => $to, 'user_id' => $actor->id, 'note' => $note]);
        } finally {
            self::$depth--;
        }
    }

    private function authorise(User $actor, Permission $permission): void
    {
        if (! $actor->canDo($permission)) {
            throw new AuthorizationException('You are not permitted to perform this action.');
        }
    }
}

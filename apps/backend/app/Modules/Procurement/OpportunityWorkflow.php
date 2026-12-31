<?php

namespace App\Modules\Procurement;

use App\Modules\Identity\Models\User;
use App\Modules\Identity\Permission;
use App\Modules\Procurement\Enums\OpportunityStatus as S;
use App\Modules\Procurement\Models\Opportunity;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Opportunity lifecycle (spec §29–§30).
 *
 *   Identified → Under review → Qualification → Go / no-go decision ─go─▶ Preparing response → Submitted ⇄ Clarification
 *                                                                    └no-go▶ Withdrawn         Submitted/Clarification → Awarded | Unsuccessful
 *   Any open status → Withdrawn; any status → Archived
 *
 * - Ordinary progression needs procurement.opportunities.manage.
 * - The go/no-go decision, recording a submission and recording an award or an unsuccessful
 *   outcome need procurement.opportunities.decide, a note and (for submission and outcomes)
 *   supporting evidence. Nothing is ever set automatically, and the platform never submits tenders.
 * - A "go" with mandatory qualification checks that are not met or unknown needs an explicit
 *   acknowledgement from the decision maker; the unresolved checks are written into the history.
 */
class OpportunityWorkflow
{
    private static int $depth = 0;

    /** @var array<string, list<S>> */
    private const NEXT = [
        'identified' => [S::UnderReview, S::Withdrawn],
        'under_review' => [S::Qualification, S::Withdrawn],
        'qualification' => [S::GoNoGo, S::Withdrawn],
        'go_no_go' => [S::Qualification],
        'preparing_response' => [S::Submitted, S::Withdrawn],
        'submitted' => [S::Clarification, S::Awarded, S::Unsuccessful, S::Withdrawn],
        'clarification' => [S::Submitted, S::Awarded, S::Unsuccessful, S::Withdrawn],
        'awarded' => [],
        'unsuccessful' => [],
        'withdrawn' => [],
        'archived' => [],
    ];

    /** Transitions that record an external fact or a decision, so they need the decide permission and evidence. */
    private const DECISIONS = [S::Submitted, S::Awarded, S::Unsuccessful];

    public static function isTransitioning(): bool
    {
        return self::$depth > 0;
    }

    /** @return list<S> */
    public function availableTransitions(Opportunity $o): array
    {
        $next = self::NEXT[$o->status->value];

        return $o->status === S::Archived ? [] : [...$next, S::Archived];
    }

    public function move(Opportunity $o, User $actor, S $to, ?string $note = null, ?string $evidence = null): void
    {
        $decision = in_array($to, self::DECISIONS, true);
        if (! $actor->canDo($decision ? Permission::OpportunitiesDecide : Permission::OpportunitiesManage)) {
            throw new AuthorizationException($decision
                ? 'Recording a submission or an outcome needs the opportunity decision permission.'
                : 'You are not permitted to update opportunities.');
        }
        if (! in_array($to, $this->availableTransitions($o), true)) {
            throw ValidationException::withMessages(['status' => "An opportunity can't move from {$o->status->label()} to {$to->label()}."]);
        }
        if ($to === S::PreparingResponse) {
            throw ValidationException::withMessages(['status' => 'Record a go decision to start preparing a response.']);
        }
        if ($decision && (blank($note) || blank($evidence))) {
            throw ValidationException::withMessages(['evidence' => 'Recording a submission or an outcome needs a note and supporting evidence (for example the portal confirmation or the buyer\'s letter).']);
        }
        if ($to === S::Withdrawn && blank($note)) {
            throw ValidationException::withMessages(['note' => 'Explain why the opportunity is being withdrawn.']);
        }

        $this->apply($o, $actor, $to, $note, $evidence);
    }

    /**
     * Records the human go/no-go decision. A "go" moves the opportunity to Preparing response;
     * a "no-go" withdraws it.
     */
    public function decide(Opportunity $o, User $actor, bool $go, string $rationale, bool $acknowledgeUnresolved = false): void
    {
        if (! $actor->canDo(Permission::OpportunitiesDecide)) {
            throw new AuthorizationException('Only an authorised decision maker can record a go/no-go decision.');
        }
        if ($o->status !== S::GoNoGo) {
            throw ValidationException::withMessages(['status' => 'Move the opportunity to "Go / no-go decision" first.']);
        }
        if (trim($rationale) === '') {
            throw ValidationException::withMessages(['rationale' => 'Record the reasons for the decision.']);
        }
        $unresolved = $o->unresolvedMandatoryChecks();
        if ($go && $unresolved !== [] && ! $acknowledgeUnresolved) {
            throw ValidationException::withMessages(['checks' => ['These mandatory checks are not met or still unknown:', ...$unresolved,
                'Resolve them, or explicitly acknowledge them to proceed.']]);
        }

        $note = ($go ? 'Go' : 'No-go').' decision: '.$rationale
            .($go && $unresolved !== [] ? "\nProceeding with unresolved mandatory checks: ".implode('; ', $unresolved) : '');

        $this->apply($o, $actor, $go ? S::PreparingResponse : S::Withdrawn, $note, null, function (Opportunity $fresh) use ($go, $actor, $rationale) {
            $fresh->decision = $go ? 'go' : 'no_go';
            $fresh->decision_by = $actor->id;
            $fresh->decision_at = now();
            $fresh->decision_rationale = $rationale;
        });
    }

    private function apply(Opportunity $o, User $actor, S $to, ?string $note, ?string $evidence, ?callable $extra = null): void
    {
        self::$depth++;
        try {
            DB::transaction(function () use ($o, $actor, $to, $note, $evidence, $extra) {
                $fresh = Opportunity::query()->lockForUpdate()->findOrFail($o->id);
                $from = $fresh->status;
                if ($extra !== null) {
                    $extra($fresh);
                }
                $fresh->status = $to;
                $fresh->save();
                $fresh->statusHistory()->create(['from_status' => $from, 'to_status' => $to, 'user_id' => $actor->id, 'note' => $note, 'evidence' => $evidence]);
                $o->setRawAttributes($fresh->getAttributes(), true);
            });
        } finally {
            self::$depth--;
        }
        app(DeadlineSync::class)->forOpportunity($o);
    }
}

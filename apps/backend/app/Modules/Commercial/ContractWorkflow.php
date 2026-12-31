<?php

namespace App\Modules\Commercial;

use App\Modules\Audit\AuditLogger;
use App\Modules\Commercial\Enums\ContractStatus;
use App\Modules\Commercial\Models\CommercialDocument;
use App\Modules\Commercial\Models\Contract;
use App\Modules\Commercial\Models\ContractMilestone;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Permission;
use App\Modules\Procurement\DeadlineSync;
use App\Modules\Procurement\Enums\DeadlineKind;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Contract register lifecycle (spec §28–§29):
 *
 *   Draft → Awaiting signature → Executed (authorised confirmation + evidence) → Active → Completed
 *   Executed/Active → Terminated (reason) | Expired (end date passed);  closed → Archived
 *
 * - Executed needs commercial.contracts.execute, a written description of the evidence, an agreed
 *   value with currency when a value applies, and (where uploaded) a cleared signed document.
 *   The platform never signs, generates signatures, renews, terminates or amends anything.
 * - Dates (start, renewal, end, notice deadline, review, milestones) are synced to the shared
 *   deadline engine for reminders; reminders stop when the contract closes.
 */
class ContractWorkflow
{
    private static int $depth = 0;

    public function __construct(private readonly DeadlineSync $deadlines) {}

    public static function isTransitioning(): bool
    {
        return self::$depth > 0;
    }

    public function sendForSignature(Contract $c, User $actor): void
    {
        $this->authorise($actor, Permission::ContractsManage);
        $this->transition($c, $actor, [ContractStatus::Draft], ContractStatus::AwaitingSignature, 'Sent for signature (outside the platform)');
    }

    public function confirmExecution(Contract $c, User $actor, string $evidence, ?CommercialDocument $signed = null): void
    {
        $this->authorise($actor, Permission::ContractsExecute);
        if (mb_strlen(trim($evidence)) < 10) {
            throw ValidationException::withMessages(['evidence' => 'Describe the evidence of execution: who signed, when, and where the signed copy is held.']);
        }
        if ($c->agreed_value !== null && $c->currency === null) {
            throw ValidationException::withMessages(['currency' => 'Record the currency of the agreed value.']);
        }
        if ($c->start_on === null) {
            throw ValidationException::withMessages(['start_on' => 'Record the contract start date.']);
        }
        if ($signed !== null) {
            $latest = $signed->latestVersion;
            if ($latest === null || ! $latest->isCleared()) {
                throw ValidationException::withMessages(['signed_document' => 'The signed document must be uploaded and cleared (malware scan or security review) first.']);
            }
        }
        $this->transition($c, $actor, [ContractStatus::Draft, ContractStatus::AwaitingSignature], ContractStatus::Executed, 'Execution confirmed',
            function (Contract $x) use ($actor, $evidence, $signed) {
                $x->executed_at = now();
                $x->execution_confirmed_by = $actor->id;
                $x->execution_evidence = $evidence;
                if ($signed !== null) {
                    $x->signed_document_id = $signed->id;
                }
            });
        app(AuditLogger::class)->record('contract.executed', $c, "{$c->reference} execution confirmed");
    }

    public function activate(Contract $c, User $actor): void
    {
        $this->authorise($actor, Permission::ContractsExecute);
        $this->transition($c, $actor, [ContractStatus::Executed], ContractStatus::Active, 'Delivery started');
    }

    public function complete(Contract $c, User $actor, string $note): void
    {
        $this->authorise($actor, Permission::ContractsExecute);
        $this->transition($c, $actor, [ContractStatus::Executed, ContractStatus::Active], ContractStatus::Completed, $note ?: 'Completed');
    }

    public function terminate(Contract $c, User $actor, string $reason): void
    {
        $this->authorise($actor, Permission::ContractsExecute);
        if (blank($reason)) {
            throw ValidationException::withMessages(['reason' => 'Record the termination reason and the notice given.']);
        }
        $this->transition($c, $actor, [ContractStatus::Executed, ContractStatus::Active], ContractStatus::Terminated, $reason,
            fn (Contract $x) => $x->close_reason = $reason);
        app(AuditLogger::class)->record('contract.terminated', $c, $reason);
    }

    public function archive(Contract $c, User $actor): void
    {
        $this->authorise($actor, Permission::ContractsManage);
        $this->transition($c, $actor, [ContractStatus::Draft, ContractStatus::Completed, ContractStatus::Expired, ContractStatus::Terminated],
            ContractStatus::Archived, 'Archived');
    }

    /** Marks contracts past their end date as expired (scheduler). Never renews anything. */
    public function expireEnded(): int
    {
        $n = 0;
        Contract::query()->whereIn('status', [ContractStatus::Executed->value, ContractStatus::Active->value])->whereNotNull('end_on')
            ->whereDate('end_on', '<', today())->each(function (Contract $c) use (&$n) {
                $this->transition($c, null, [ContractStatus::Executed, ContractStatus::Active], ContractStatus::Expired, 'The end date passed. Renewal, if any, must be recorded separately.');
                $n++;
            });

        return $n;
    }

    /** Keeps every contract date in the shared deadline engine. */
    public function syncDeadlines(Contract $c): void
    {
        $open = $c->reminderIsActive();
        $label = "{$c->reference} {$c->title}";
        foreach ([
            [DeadlineKind::ContractStart, $c->start_on, "Contract starts: {$label}", $c->status === ContractStatus::AwaitingSignature || $c->status === ContractStatus::Executed],
            [DeadlineKind::ContractRenewal, $c->renewal_on, "Renewal decision: {$label}", $open],
            [DeadlineKind::ContractExpiry, $c->end_on, "Contract ends: {$label}", $open],
            [DeadlineKind::ContractNotice, $c->noticeDeadline(), "Last day to give notice: {$label}", $open],
            [DeadlineKind::ContractReview, $c->review_on, "Commercial review: {$label}", $open],
        ] as [$kind, $date, $title, $active]) {
            $this->deadlines->sync($c, $kind, $this->deadlines->dueAtNine($date), 'Europe/London', $title, $c->responsible_id, cancel: ! $active);
        }
        foreach ($c->milestones()->get() as $m) {
            /** @var ContractMilestone $m */
            $this->deadlines->sync($m, DeadlineKind::ContractMilestone, $this->deadlines->dueAtNine($m->due_on), 'Europe/London',
                "Milestone: {$m->title} ({$c->reference})", $c->responsible_id, cancel: ! $open, complete: $m->completed_at !== null);
        }
    }

    private function transition(Contract $c, ?User $actor, array $from, ContractStatus $to, string $note, ?callable $apply = null): void
    {
        DB::transaction(function () use ($c, $actor, $from, $to, $note, $apply) {
            /** @var Contract $locked */
            $locked = Contract::query()->lockForUpdate()->findOrFail($c->id);
            if (! in_array($locked->status, $from, true)) {
                throw ValidationException::withMessages(['status' => "This action isn't available while the contract is {$locked->status->label()}."]);
            }
            $previous = $locked->status;
            self::$depth++;
            try {
                if ($apply) {
                    $apply($locked);
                }
                $locked->status = $to;
                $locked->save();
            } finally {
                self::$depth--;
            }
            $locked->events()->create(['from_status' => $previous->value, 'to_status' => $to->value, 'user_id' => $actor?->id, 'note' => mb_substr($note, 0, 1000)]);
            $c->setRawAttributes($locked->getAttributes(), true);
        });
        $this->syncDeadlines($c);
    }

    private function authorise(User $actor, Permission $permission): void
    {
        if (! $actor->canDo($permission)) {
            throw new AuthorizationException('You are not permitted to perform this action.');
        }
    }
}

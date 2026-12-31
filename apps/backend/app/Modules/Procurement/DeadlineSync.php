<?php

namespace App\Modules\Procurement;

use App\Modules\Procurement\Enums\CredentialStatus;
use App\Modules\Procurement\Enums\DeadlineKind;
use App\Modules\Procurement\Enums\OpportunityStatus;
use App\Modules\Procurement\Enums\RegistrationStatus;
use App\Modules\Procurement\Enums\RequirementStatus;
use App\Modules\Procurement\Enums\VersionStatus;
use App\Modules\Procurement\Models\Deadline;
use App\Modules\Procurement\Models\DocumentVersion;
use App\Modules\Procurement\Models\InsurancePolicy;
use App\Modules\Procurement\Models\Opportunity;
use App\Modules\Procurement\Models\OpportunityRequirement;
use App\Modules\Procurement\Models\SupplierCredential;
use App\Modules\Procurement\Models\SupplierRegistration;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Keeps procurement_deadlines in step with the records that own the dates (spec §32), so
 * reminders come from one place. Called from model observers and the workflows.
 *
 * - Date-only sources (renewals, reviews, expiries) fall due at 09:00 UK time on that date.
 * - Opportunity deadlines keep the buyer's timezone.
 * - A deadline is cancelled (not deleted) when its source is closed, archived or loses its date,
 *   so no reminder is sent for archived or cancelled work, and the history stays readable.
 */
class DeadlineSync
{
    private const LOCAL_TZ = 'Europe/London';

    public function forOpportunity(Opportunity $o): void
    {
        $closed = $o->isClosed();
        $submitted = in_array($o->status, [OpportunityStatus::Submitted, OpportunityStatus::Clarification, OpportunityStatus::Awarded, OpportunityStatus::Unsuccessful], true);

        $this->put($o, DeadlineKind::Clarification, $o->clarification_deadline, $o->deadline_timezone,
            "Clarification deadline: {$o->title}", $o->responsible_user_id, cancel: $closed || $submitted);
        $this->put($o, DeadlineKind::Submission, $o->submission_deadline, $o->deadline_timezone,
            "Submission deadline: {$o->title}", $o->responsible_user_id, cancel: $closed, complete: $submitted);

        // Custom milestones and requirement due dates stop with the opportunity.
        if ($closed) {
            Deadline::query()->active()->where('deadlineable_type', $o->getMorphClass())->where('deadlineable_id', $o->id)
                ->update(['cancelled_at' => now()]);
            foreach ($o->requirements()->get() as $r) {
                $this->forRequirement($r);
            }
        }
    }

    public function forRequirement(OpportunityRequirement $r): void
    {
        $o = $r->opportunity;
        $done = in_array($r->status, [RequirementStatus::Met, RequirementStatus::NotApplicable], true);
        $this->put($r, DeadlineKind::DocumentPreparation, $r->due_at, $o->deadline_timezone,
            "Requirement due: {$r->title} ({$o->title})", $r->responsible_user_id ?? $o->responsible_user_id,
            cancel: $o->isClosed(), complete: $done);
    }

    public function forCredential(SupplierCredential $c): void
    {
        $this->put($c, DeadlineKind::CredentialRenewal, $this->dateDue($c->expiry_date), self::LOCAL_TZ,
            "Credential expires: {$c->name} ({$c->issuer})", $c->responsible_user_id,
            cancel: $c->status !== CredentialStatus::Active);
    }

    public function forInsurance(InsurancePolicy $p): void
    {
        $this->put($p, DeadlineKind::InsuranceRenewal, $this->dateDue($p->expiry_date), self::LOCAL_TZ,
            'Insurance expires: '.$p->insurance_type->label().($p->provider ? " ({$p->provider})" : ''), $p->responsible_user_id);
    }

    public function forRegistration(SupplierRegistration $r): void
    {
        $date = $r->renewal_date ?? $r->expiry_date;
        $active = in_array($r->status, [RegistrationStatus::Registered, RegistrationStatus::Submitted, RegistrationStatus::UnderReview], true);
        $this->put($r, DeadlineKind::RegistrationRenewal, $this->dateDue($date), self::LOCAL_TZ,
            "Registration renewal: {$r->platform_name}", $r->responsible_user_id, cancel: ! $active);
    }

    public function forDocumentVersion(DocumentVersion $v): void
    {
        $live = $v->status === VersionStatus::Published;
        $owner = $v->document->owner_id;
        $this->put($v, DeadlineKind::PolicyReview, $this->dateDue($v->review_date), self::LOCAL_TZ,
            "Review due: {$v->document->title} v{$v->version_label}", $owner, cancel: ! $live);
        $this->put($v, DeadlineKind::DocumentExpiry, $this->dateDue($v->expiry_date), self::LOCAL_TZ,
            "Document expires: {$v->document->title} v{$v->version_label}", $owner, cancel: ! $live);
    }

    /**
     * Shared entry point for other modules (Sprint 5 tasks, contracts, proposals, partnerships;
     * ADR-041). The source should implement Notifications\Remindable so the engine knows who to
     * remind and whether it is still active.
     *
     * @param  ?list<string>  $offsets  per-deadline reminder windows, e.g. ['1d', '1h']
     */
    public function sync(Model $source, DeadlineKind $kind, ?\DateTimeInterface $due, string $tz, string $title, ?int $responsible,
        bool $cancel = false, bool $complete = false, ?array $offsets = null): void
    {
        $this->put($source, $kind, $due, $tz, $title, $responsible, $cancel, $complete);
        if ($offsets !== null) {
            Deadline::query()->where('deadlineable_type', $source->getMorphClass())->where('deadlineable_id', $source->getKey())
                ->where('kind', $kind)->update(['reminder_offsets' => json_encode($offsets)]);
        }
    }

    /** Date-only commercial dates fall due at 09:00 UK time, like procurement renewals. */
    public function dueAtNine(?CarbonInterface $date): ?Carbon
    {
        return $this->dateDue($date);
    }

    private function dateDue(?CarbonInterface $date): ?Carbon
    {
        return $date === null ? null : Carbon::parse($date->format('Y-m-d').' 09:00', self::LOCAL_TZ)->utc();
    }

    private function put(Model $source, DeadlineKind $kind, ?\DateTimeInterface $due, string $tz, string $title, ?int $responsible, bool $cancel = false, bool $complete = false): void
    {
        $existing = Deadline::query()->where('deadlineable_type', $source->getMorphClass())
            ->where('deadlineable_id', $source->getKey())->where('kind', $kind)->first();

        if ($due === null) {
            $existing?->forceFill(['cancelled_at' => $existing->cancelled_at ?? now()])->save();

            return;
        }

        $deadline = $existing ?? new Deadline;
        $deadline->forceFill([
            'deadlineable_type' => $source->getMorphClass(),
            'deadlineable_id' => $source->getKey(),
            'kind' => $kind,
            'title' => mb_substr($title, 0, 255),
            'due_at' => Carbon::instance($due)->utc(),
            'timezone' => $tz,
            'responsible_user_id' => $responsible,
            'is_managed' => true,
            'cancelled_at' => $cancel ? ($deadline->cancelled_at ?? now()) : null,
            'completed_at' => $complete ? ($deadline->completed_at ?? now()) : null,
        ])->save();
    }
}

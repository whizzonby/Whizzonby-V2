<?php

namespace App\Modules\Procurement\Models;

use App\Modules\Audit\Concerns\Auditable;
use App\Modules\Content\Models\Service;
use App\Modules\Enquiries\Models\Enquiry;
use App\Modules\Identity\Models\User;
use App\Modules\Portfolio\Models\Industry;
use App\Modules\Procurement\Concerns\StoresInstantsInAppTimezone;
use App\Modules\Procurement\Enums\CheckOutcome;
use App\Modules\Procurement\Enums\OpportunityStatus;
use App\Modules\Procurement\Enums\Priority;
use App\Modules\Procurement\OpportunityWorkflow;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use LogicException;

/**
 * An internally recorded tender opportunity (spec §28). Internal only: no public route, API or
 * sitemap entry exists for it.
 *
 * Deadlines are stored as UTC instants together with the buyer's original timezone, which is
 * always shown next to them (spec §32). Values are stored only when known: nothing is estimated.
 *
 * @property int $id
 * @property string $reference
 * @property string $title
 * @property string $procuring_organisation
 * @property ?string $country
 * @property ?string $jurisdiction
 * @property ?string $portal
 * @property ?string $official_url
 * @property ?string $tender_reference
 * @property ?string $procedure_type
 * @property ?string $description
 * @property ?string $estimated_value
 * @property ?string $currency
 * @property ?Carbon $publication_date
 * @property ?Carbon $clarification_deadline
 * @property ?Carbon $submission_deadline
 * @property string $deadline_timezone
 * @property ?Carbon $expected_award_date
 * @property ?int $responsible_user_id
 * @property Priority $priority
 * @property OpportunityStatus $status
 * @property ?string $decision
 * @property ?int $decision_by
 * @property ?Carbon $decision_at
 * @property ?string $decision_rationale
 * @property ?string $supplier_requirements
 * @property ?string $internal_notes
 * @property ?int $enquiry_id
 * @property bool $is_fixture
 */
class Opportunity extends Model
{
    use Auditable, StoresInstantsInAppTimezone;

    protected $table = 'procurement_opportunities';

    /** Mirrors the column defaults, so a new model's in-memory state matches the database. */
    protected $attributes = [
        'status' => 'identified',
        'priority' => 'medium',
        'deadline_timezone' => 'Europe/London',
        'is_fixture' => false,
    ];

    protected $fillable = ['title', 'procuring_organisation', 'country', 'jurisdiction', 'portal', 'official_url', 'tender_reference',
        'procedure_type', 'description', 'estimated_value', 'currency', 'publication_date', 'clarification_deadline',
        'submission_deadline', 'deadline_timezone', 'expected_award_date', 'responsible_user_id', 'priority',
        'supplier_requirements', 'internal_notes', 'enquiry_id',
        // Sprint 5: CRM links (ids only; the CRM module owns those records, so no relation here: ADR-042).
        'organisation_id', 'contact_id'];

    /** Statuses in which nothing more happens: no reminders are sent. */
    public const CLOSED = [OpportunityStatus::Awarded, OpportunityStatus::Unsuccessful, OpportunityStatus::Withdrawn, OpportunityStatus::Archived];

    protected function casts(): array
    {
        return [
            'status' => OpportunityStatus::class,
            'priority' => Priority::class,
            'estimated_value' => 'decimal:2',
            'publication_date' => 'date',
            'clarification_deadline' => 'immutable_datetime',
            'submission_deadline' => 'immutable_datetime',
            'expected_award_date' => 'date',
            'decision_at' => 'datetime',
            'is_fixture' => 'boolean',
        ];
    }

    public function auditRedacted(): array
    {
        return ['internal_notes', 'decision_rationale'];
    }

    protected static function booted(): void
    {
        static::creating(function (Opportunity $o) {
            $o->reference ??= self::newReference();
            $o->status ??= OpportunityStatus::Identified;
        });
        static::updating(function (Opportunity $o) {
            if (($o->isDirty('status') || $o->isDirty('decision')) && ! OpportunityWorkflow::isTransitioning()) {
                throw new LogicException('Opportunity status and decisions change only through the opportunity workflow.');
            }
        });
        static::saving(function (Opportunity $o) {
            if (! in_array($o->deadline_timezone, timezone_identifiers_list(), true)) {
                $o->deadline_timezone = 'Europe/London';
            }
            if ($o->estimated_value === null) {
                $o->currency = $o->currency ?: null;
            }
        });
    }

    public static function newReference(): string
    {
        do {
            $ref = 'OP-'.Str::upper(Str::random(8));
        } while (self::query()->where('reference', $ref)->exists());

        return $ref;
    }

    public function isClosed(): bool
    {
        return in_array($this->status, self::CLOSED, true);
    }

    /** A deadline in the buyer's timezone, with the zone named, e.g. "12 Mar 2027, 12:00 (Europe/London)". */
    public function localDeadline(?\DateTimeInterface $instant): ?string
    {
        return $instant === null ? null : Carbon::instance($instant)->setTimezone($this->deadline_timezone)->format('j M Y, H:i').' ('.$this->deadline_timezone.')';
    }

    /** @return list<string> mandatory checks that are not met or still unknown */
    public function unresolvedMandatoryChecks(): array
    {
        return $this->qualificationChecks()->where('is_mandatory', true)
            ->whereIn('outcome', [CheckOutcome::NotMet, CheckOutcome::Unknown])->get()
            ->map(fn (QualificationCheck $c) => $c->area->label().($c->question ? ': '.$c->question : '').' ('.$c->outcome->label().')')
            ->values()->all();
    }

    /** @return BelongsTo<User, $this> */
    public function responsible(): BelongsTo
    {
        return $this->belongsTo(User::class, 'responsible_user_id');
    }

    /** @return BelongsTo<User, $this> */
    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decision_by');
    }

    /** @return BelongsTo<Enquiry, $this> */
    public function enquiry(): BelongsTo
    {
        return $this->belongsTo(Enquiry::class);
    }

    /** @return BelongsToMany<Service, $this> */
    public function services(): BelongsToMany
    {
        return $this->belongsToMany(Service::class, 'procurement_opportunity_service', 'procurement_opportunity_id');
    }

    /** @return BelongsToMany<Industry, $this> */
    public function industries(): BelongsToMany
    {
        return $this->belongsToMany(Industry::class, 'procurement_opportunity_industry', 'procurement_opportunity_id');
    }

    /** @return HasMany<OpportunityStatusChange, $this> */
    public function statusHistory(): HasMany
    {
        return $this->hasMany(OpportunityStatusChange::class, 'procurement_opportunity_id')->latest('id');
    }

    /** @return HasMany<QualificationCheck, $this> */
    public function qualificationChecks(): HasMany
    {
        return $this->hasMany(QualificationCheck::class, 'procurement_opportunity_id')->orderBy('sort_order')->orderBy('id');
    }

    /** @return HasMany<OpportunityRequirement, $this> */
    public function requirements(): HasMany
    {
        return $this->hasMany(OpportunityRequirement::class, 'procurement_opportunity_id');
    }

    /** @return MorphMany<Deadline, $this> */
    public function deadlines(): MorphMany
    {
        return $this->morphMany(Deadline::class, 'deadlineable')->orderBy('due_at');
    }
}

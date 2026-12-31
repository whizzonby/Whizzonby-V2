<?php

namespace App\Modules\BusinessDevelopment\Models;

use App\Modules\Audit\Concerns\Auditable;
use App\Modules\BusinessDevelopment\Concerns\HasReference;
use App\Modules\BusinessDevelopment\Enums\OpportunityType;
use App\Modules\BusinessDevelopment\Enums\PipelineStage;
use App\Modules\BusinessDevelopment\Enums\Priority;
use App\Modules\BusinessDevelopment\PipelineWorkflow;
use App\Modules\Content\Models\Service;
use App\Modules\Enquiries\Models\Enquiry;
use App\Modules\Identity\Models\User;
use App\Modules\Procurement\Models\Opportunity as ProcurementOpportunity;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * A commercial (sales) opportunity (spec §13). When linked to a procurement tender it is the
 * single owner of value, probability and close date for reporting (ADR-042): the tender itself
 * never enters the commercial pipeline totals.
 *
 * Stage changes only through PipelineWorkflow. Values stay optional until known; probability is a
 * manual assumption, never calculated.
 *
 * @property ?int $marketing_campaign_id
 * @property ?string $channel
 * @property int $id
 * @property string $reference
 * @property string $title
 * @property ?int $organisation_id
 * @property ?int $contact_id
 * @property ?int $lead_id
 * @property ?int $enquiry_id
 * @property ?int $procurement_opportunity_id
 * @property ?int $partnership_id
 * @property OpportunityType $opportunity_type
 * @property ?string $description
 * @property ?string $business_requirements
 * @property ?string $estimated_value
 * @property ?string $currency
 * @property ?Carbon $expected_decision_on
 * @property ?Carbon $expected_close_on
 * @property ?int $probability
 * @property PipelineStage $stage
 * @property ?int $assigned_to
 * @property Priority $priority
 * @property ?string $next_action
 * @property ?Carbon $next_action_on
 * @property ?string $close_reason
 * @property ?string $won_evidence
 * @property ?Carbon $closed_at
 * @property ?string $qualification_decision
 * @property ?string $qualification_note
 * @property ?int $qualified_by
 * @property ?Carbon $qualified_at
 * @property ?string $notes
 * @property bool $is_fixture
 * @property Carbon $created_at
 * @property-read ?Organisation $organisation
 * @property-read ?ProcurementOpportunity $procurementOpportunity
 */
class CommercialOpportunity extends Model
{
    use Auditable, HasReference;

    public const REFERENCE_PREFIX = 'CO';

    protected $fillable = ['title', 'organisation_id', 'contact_id', 'partnership_id', 'opportunity_type', 'description',
        'business_requirements', 'estimated_value', 'currency', 'expected_decision_on', 'expected_close_on', 'probability',
        'assigned_to', 'priority', 'next_action', 'next_action_on', 'notes'];

    protected function casts(): array
    {
        return [
            'opportunity_type' => OpportunityType::class,
            'stage' => PipelineStage::class,
            'priority' => Priority::class,
            'estimated_value' => 'decimal:2',
            'probability' => 'integer',
            'expected_decision_on' => 'date',
            'expected_close_on' => 'date',
            'next_action_on' => 'date',
            'closed_at' => 'datetime',
            'qualified_at' => 'datetime',
            'is_fixture' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (CommercialOpportunity $o) {
            $o->stage ??= PipelineStage::New;
            $o->created_by ??= auth()->id();
        });
        static::updating(function (CommercialOpportunity $o) {
            if ($o->isDirty(['stage', 'closed_at', 'won_evidence', 'qualification_decision']) && ! PipelineWorkflow::isTransitioning()) {
                throw new LogicException('Stage, closure and qualification change only through PipelineWorkflow.');
            }
        });
        static::saving(function (CommercialOpportunity $o) {
            if ($o->estimated_value === null || $o->estimated_value === '') {
                $o->estimated_value = null;
            }
            if ($o->probability !== null && ($o->probability < 0 || $o->probability > 100)) {
                throw new LogicException('Probability must be between 0 and 100.');
            }
        });
    }

    /** @return BelongsTo<Organisation, $this> */
    public function organisation(): BelongsTo
    {
        return $this->belongsTo(Organisation::class);
    }

    /** @return BelongsTo<Contact, $this> */
    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class);
    }

    /** @return BelongsTo<Lead, $this> */
    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }

    /** @return BelongsTo<Enquiry, $this> */
    public function enquiry(): BelongsTo
    {
        return $this->belongsTo(Enquiry::class);
    }

    /** @return BelongsTo<ProcurementOpportunity, $this> */
    public function procurementOpportunity(): BelongsTo
    {
        return $this->belongsTo(ProcurementOpportunity::class);
    }

    /** @return BelongsTo<Partnership, $this> */
    public function partnership(): BelongsTo
    {
        return $this->belongsTo(Partnership::class);
    }

    /** @return BelongsTo<User, $this> */
    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    /** @return BelongsToMany<Service, $this> */
    public function services(): BelongsToMany
    {
        return $this->belongsToMany(Service::class);
    }

    /** @return HasMany<OpportunityStageChange, $this> */
    public function stageHistory(): HasMany
    {
        return $this->hasMany(OpportunityStageChange::class)->latest('created_at')->latest('id');
    }

    /** @return HasMany<QualificationItem, $this> */
    public function qualificationItems(): HasMany
    {
        return $this->hasMany(QualificationItem::class)->orderBy('sort_order');
    }

    /** @return HasMany<Activity, $this> */
    public function activities(): HasMany
    {
        return $this->hasMany(Activity::class);
    }

    /** @param Builder<CommercialOpportunity> $q */
    public function scopeOpen(Builder $q): void
    {
        $q->whereNotIn('stage', array_map(fn (PipelineStage $s) => $s->value, PipelineStage::closed()));
    }

    public function isClosed(): bool
    {
        return $this->stage->isClosed();
    }
}

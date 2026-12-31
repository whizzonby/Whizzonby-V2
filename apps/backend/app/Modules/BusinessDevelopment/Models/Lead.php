<?php

namespace App\Modules\BusinessDevelopment\Models;

use App\Modules\Audit\Concerns\Auditable;
use App\Modules\BusinessDevelopment\Concerns\HasReference;
use App\Modules\BusinessDevelopment\Enums\LeadSource;
use App\Modules\BusinessDevelopment\Enums\LeadStatus;
use App\Modules\BusinessDevelopment\Enums\Priority;
use App\Modules\BusinessDevelopment\LeadWorkflow;
use App\Modules\Content\Models\Service;
use App\Modules\Enquiries\Models\Enquiry;
use App\Modules\Identity\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * A lead (spec §11). Status changes only through LeadWorkflow, which records the history.
 *
 * @property ?int $marketing_campaign_id
 * @property ?string $channel
 * @property int $id
 * @property string $reference
 * @property string $title
 * @property ?int $organisation_id
 * @property ?int $contact_id
 * @property LeadSource $source
 * @property ?string $source_reference
 * @property ?int $enquiry_id
 * @property ?string $description
 * @property ?string $estimated_value
 * @property ?string $currency
 * @property Priority $priority
 * @property ?int $assigned_to
 * @property LeadStatus $status
 * @property ?string $next_action
 * @property ?Carbon $next_follow_up_on
 * @property ?string $disqualification_reason
 * @property ?Carbon $converted_at
 * @property ?int $converted_opportunity_id
 * @property ?string $notes
 * @property bool $is_fixture
 * @property-read ?Organisation $organisation
 * @property-read ?Contact $contact
 */
class Lead extends Model
{
    use Auditable, HasReference;

    public const REFERENCE_PREFIX = 'LD';

    protected $fillable = ['title', 'organisation_id', 'contact_id', 'source', 'source_reference', 'description', 'estimated_value',
        'currency', 'priority', 'assigned_to', 'next_action', 'next_follow_up_on', 'notes'];

    protected function casts(): array
    {
        return [
            'source' => LeadSource::class,
            'status' => LeadStatus::class,
            'priority' => Priority::class,
            'estimated_value' => 'decimal:2',
            'next_follow_up_on' => 'date',
            'converted_at' => 'datetime',
            'is_fixture' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Lead $l) {
            $l->status ??= LeadStatus::New;
            $l->created_by ??= auth()->id();
        });
        static::updating(function (Lead $l) {
            if ($l->isDirty('status') && ! LeadWorkflow::isTransitioning()) {
                throw new LogicException('Lead status changes only through LeadWorkflow.');
            }
        });
        static::saving(function (Lead $l) {
            if ($l->estimated_value === null || $l->estimated_value === '') {
                $l->estimated_value = null;
                $l->currency = null;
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

    /** @return BelongsTo<Enquiry, $this> */
    public function enquiry(): BelongsTo
    {
        return $this->belongsTo(Enquiry::class);
    }

    /** @return BelongsTo<User, $this> */
    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    /** @return BelongsTo<CommercialOpportunity, $this> */
    public function convertedOpportunity(): BelongsTo
    {
        return $this->belongsTo(CommercialOpportunity::class, 'converted_opportunity_id');
    }

    /** @return BelongsToMany<Service, $this> */
    public function services(): BelongsToMany
    {
        return $this->belongsToMany(Service::class);
    }

    /** @return HasMany<LeadStatusChange, $this> */
    public function statusHistory(): HasMany
    {
        return $this->hasMany(LeadStatusChange::class)->latest('created_at')->latest('id');
    }

    /** @return HasMany<Activity, $this> */
    public function activities(): HasMany
    {
        return $this->hasMany(Activity::class);
    }

    public function isOpen(): bool
    {
        return in_array($this->status, [LeadStatus::New, LeadStatus::Contacted, LeadStatus::Qualifying, LeadStatus::Qualified], true);
    }
}

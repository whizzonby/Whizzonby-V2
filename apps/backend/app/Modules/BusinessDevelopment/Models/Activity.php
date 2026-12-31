<?php

namespace App\Modules\BusinessDevelopment\Models;

use App\Modules\Audit\Concerns\Auditable;
use App\Modules\BusinessDevelopment\Enums\ActivityType;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Permission;
use App\Modules\Procurement\Concerns\StoresInstantsInAppTimezone;
use App\Modules\Procurement\Models\Opportunity as ProcurementOpportunity;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * An interaction on the unified timeline (spec §17). Confidential activities are visible only to
 * their author and to users with crm.activities.confidential (scope `visibleTo`).
 *
 * @property int $id
 * @property string $subject
 * @property ActivityType $type
 * @property Carbon $occurred_at
 * @property ?int $user_id
 * @property ?int $organisation_id
 * @property ?int $contact_id
 * @property ?int $lead_id
 * @property ?int $commercial_opportunity_id
 * @property ?int $procurement_opportunity_id
 * @property ?string $outcome
 * @property ?string $notes
 * @property bool $is_confidential
 * @property ?string $next_action
 * @property bool $is_fixture
 * @property ?int $created_by
 */
class Activity extends Model
{
    // Times are stored as UTC instants whatever timezone they were entered in (Sprint 4 concern).
    use Auditable, StoresInstantsInAppTimezone;

    protected $fillable = ['subject', 'type', 'occurred_at', 'user_id', 'organisation_id', 'contact_id', 'lead_id',
        'commercial_opportunity_id', 'procurement_opportunity_id', 'outcome', 'notes', 'is_confidential', 'next_action'];

    protected function casts(): array
    {
        return ['type' => ActivityType::class, 'occurred_at' => 'datetime', 'is_confidential' => 'boolean', 'is_fixture' => 'boolean'];
    }

    /** Notes may hold sensitive commercial detail: changes are recorded, the text is not copied into the audit log. */
    public function auditRedacted(): array
    {
        return ['notes', 'outcome'];
    }

    protected static function booted(): void
    {
        static::creating(function (Activity $a) {
            $a->created_by ??= auth()->id();
            $a->user_id ??= auth()->id();
        });
    }

    /** @param Builder<Activity> $q */
    public function scopeVisibleTo(Builder $q, ?User $user): void
    {
        if ($user?->canDo(Permission::CrmActivitiesConfidential)) {
            return;
        }
        $q->where(fn (Builder $w) => $w->where('is_confidential', false)
            ->orWhere('created_by', $user->id ?? 0)->orWhere('user_id', $user->id ?? 0));
    }

    public function isVisibleTo(?User $user): bool
    {
        return ! $this->is_confidential || $user?->canDo(Permission::CrmActivitiesConfidential)
            || ($user !== null && in_array($user->id, [$this->created_by, $this->user_id], true));
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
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

    /** @return BelongsTo<CommercialOpportunity, $this> */
    public function opportunity(): BelongsTo
    {
        return $this->belongsTo(CommercialOpportunity::class, 'commercial_opportunity_id');
    }

    /** @return BelongsTo<ProcurementOpportunity, $this> */
    public function procurementOpportunity(): BelongsTo
    {
        return $this->belongsTo(ProcurementOpportunity::class);
    }
}

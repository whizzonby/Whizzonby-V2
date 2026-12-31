<?php

namespace App\Modules\BusinessDevelopment\Models;

use App\Modules\Audit\Concerns\Auditable;
use App\Modules\BusinessDevelopment\Enums\ContactRole;
use App\Modules\BusinessDevelopment\Enums\ContactSource;
use App\Modules\BusinessDevelopment\Enums\MarketingStatus;
use App\Modules\BusinessDevelopment\Enums\PreferredChannel;
use App\Modules\BusinessDevelopment\Normalise;
use App\Modules\Identity\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A business contact (personal data). Source and purpose are mandatory (spec §9, §39). A role
 * describes how someone is involved; it never implies purchasing authority. "Unknown" marketing
 * status is never treated as consent.
 *
 * @property int $id
 * @property ?int $organisation_id
 * @property string $first_name
 * @property ?string $last_name
 * @property ?string $job_title
 * @property ?string $department
 * @property ?string $email
 * @property ?string $email_key
 * @property ?string $phone
 * @property ?string $country
 * @property ?PreferredChannel $preferred_channel
 * @property ContactRole $relationship_role
 * @property ?int $assigned_to
 * @property ContactSource $source
 * @property ?string $source_detail
 * @property string $purpose
 * @property ?Carbon $last_contacted_at
 * @property ?Carbon $next_follow_up_on
 * @property bool $do_not_contact
 * @property ?string $restriction_note
 * @property MarketingStatus $marketing_status
 * @property ?Carbon $marketing_status_at
 * @property ?string $notes
 * @property bool $legal_hold
 * @property bool $is_fixture
 * @property ?Carbon $archived_at
 * @property ?Carbon $erased_at
 * @property ?int $merged_into_id
 * @property-read string $full_name
 * @property-read ?Organisation $organisation
 */
class Contact extends Model
{
    use Auditable;

    protected $fillable = ['organisation_id', 'first_name', 'last_name', 'job_title', 'department', 'email', 'phone', 'country',
        'preferred_channel', 'relationship_role', 'assigned_to', 'source', 'source_detail', 'purpose', 'next_follow_up_on',
        'do_not_contact', 'restriction_note', 'notes'];

    protected function casts(): array
    {
        return [
            'preferred_channel' => PreferredChannel::class,
            'relationship_role' => ContactRole::class,
            'source' => ContactSource::class,
            'marketing_status' => MarketingStatus::class,
            'last_contacted_at' => 'datetime',
            'next_follow_up_on' => 'date',
            'marketing_status_at' => 'datetime',
            'do_not_contact' => 'boolean',
            'legal_hold' => 'boolean',
            'is_fixture' => 'boolean',
            'archived_at' => 'datetime',
            'erased_at' => 'datetime',
        ];
    }

    /** Personal details are recorded as changed in the audit log, never stored in clear there. */
    public function auditRedacted(): array
    {
        return ['first_name', 'last_name', 'email', 'email_key', 'phone', 'notes', 'restriction_note'];
    }

    protected static function booted(): void
    {
        static::saving(function (Contact $c) {
            $c->email_key = Normalise::email($c->email);
            $c->created_by ??= auth()->id();
            $c->marketing_status ??= MarketingStatus::Unknown;
        });
    }

    public function getFullNameAttribute(): string
    {
        return trim($this->first_name.' '.($this->last_name ?? ''));
    }

    /** @return BelongsTo<Organisation, $this> */
    public function organisation(): BelongsTo
    {
        return $this->belongsTo(Organisation::class);
    }

    /** @return BelongsTo<User, $this> */
    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    /** @return HasMany<Activity, $this> */
    public function activities(): HasMany
    {
        return $this->hasMany(Activity::class);
    }

    /** @param Builder<Contact> $q */
    public function scopeActive(Builder $q): void
    {
        $q->whereNull('archived_at')->whereNull('merged_into_id')->whereNull('erased_at');
    }

    /** True when business communication is allowed at all (direct marketing is checked separately). */
    public function mayBeContacted(): bool
    {
        return ! $this->do_not_contact && $this->erased_at === null && ! Suppression::blocks($this->email, 'all');
    }

    public function mayReceiveMarketing(): bool
    {
        return $this->mayBeContacted() && $this->marketing_status === MarketingStatus::OptedIn && ! Suppression::blocks($this->email, 'marketing');
    }
}

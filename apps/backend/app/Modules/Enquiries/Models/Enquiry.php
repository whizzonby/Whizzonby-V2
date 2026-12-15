<?php

namespace App\Modules\Enquiries\Models;

use App\Modules\Audit\Concerns\Auditable;
use App\Modules\Enquiries\EnquiryBudget;
use App\Modules\Enquiries\EnquiryCategory;
use App\Modules\Enquiries\EnquiryStatus;
use App\Modules\Identity\Models\User;
use Database\Factories\EnquiryFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A website enquiry (personal data, so access is restricted to enquiries.* permissions).
 *
 * Mass assignment is closed: the public endpoint builds records explicitly in EnquiryService, and
 * admin screens may only change status, assignment and notes.
 *
 * @property int $id
 * @property string $reference
 * @property string $full_name
 * @property ?string $organisation
 * @property string $email
 * @property ?string $phone
 * @property string $country
 * @property EnquiryCategory $category
 * @property ?string $service_slug
 * @property ?EnquiryBudget $budget
 * @property ?Carbon $expected_start
 * @property string $description
 * @property EnquiryStatus $status
 * @property ?int $assigned_to
 * @property string $privacy_notice_version
 * @property string $source
 * @property ?string $ip_hash
 * @property string $fingerprint
 * @property ?string $spam_reason
 * @property ?Carbon $internal_notified_at
 * @property ?Carbon $acknowledged_at
 * @property ?Carbon $closed_at
 * @property Carbon $created_at
 */
class Enquiry extends Model
{
    /** @use HasFactory<EnquiryFactory> */
    use Auditable, HasFactory;

    /** Only workflow fields can be filled; everything else is set explicitly by EnquiryService. */
    protected $fillable = ['status', 'assigned_to'];

    protected static function newFactory(): EnquiryFactory
    {
        return EnquiryFactory::new();
    }

    protected function casts(): array
    {
        return [
            'category' => EnquiryCategory::class,
            'status' => EnquiryStatus::class,
            'budget' => EnquiryBudget::class,
            'expected_start' => 'date',
            'internal_notified_at' => 'datetime',
            'acknowledged_at' => 'datetime',
            'closed_at' => 'datetime',
        ];
    }

    /** Personal data and internal fields are kept out of audit diffs. Status and assignment changes are still recorded. */
    public function auditRedacted(): array
    {
        return ['full_name', 'email', 'phone', 'organisation', 'description', 'ip_hash', 'fingerprint'];
    }

    public function auditIgnored(): array
    {
        return ['internal_notified_at', 'acknowledged_at'];
    }

    protected static function booted(): void
    {
        static::saving(function (Enquiry $e) {
            if ($e->isDirty('status')) {
                $e->closed_at = in_array($e->status, [EnquiryStatus::Closed, EnquiryStatus::Spam], true) ? now() : null;
            }
        });
    }

    /** @return BelongsTo<User, $this> */
    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    /** @return HasMany<EnquiryNote, $this> */
    public function notes(): HasMany
    {
        return $this->hasMany(EnquiryNote::class)->latest('created_at')->latest('id');
    }

    /** @param Builder<Enquiry> $q */
    public function scopeOpen(Builder $q): void
    {
        $q->whereIn('status', [EnquiryStatus::New, EnquiryStatus::UnderReview]);
    }

    public function isSpam(): bool
    {
        return $this->status === EnquiryStatus::Spam;
    }
}

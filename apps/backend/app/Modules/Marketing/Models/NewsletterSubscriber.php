<?php

namespace App\Modules\Marketing\Models;

use App\Modules\Audit\Concerns\Auditable;
use App\Modules\Marketing\Enums\SubscriberStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A newsletter subscriber (spec §21–§23). Tokens are stored only as SHA-256 hashes; the email
 * address never appears in a URL. Eligibility for marketing is decided by Audience, which also
 * rechecks the shared suppression list immediately before every send.
 *
 * @property int $id
 * @property string $email
 * @property ?string $first_name
 * @property list<string>|null $topics
 * @property SubscriberStatus $status
 * @property string $source
 * @property ?int $marketing_campaign_id
 * @property ?Carbon $consent_at
 * @property ?string $consent_text_version
 * @property ?string $privacy_notice_version
 * @property ?Carbon $confirmed_at
 * @property ?Carbon $unsubscribed_at
 * @property ?string $confirm_token_hash
 * @property ?Carbon $confirm_expires_at
 * @property ?Carbon $confirmation_sent_at
 * @property ?string $manage_token_hash
 * @property ?string $manage_token encrypted at rest (app key)
 * @property bool $is_fixture
 * @property-read ?Campaign $campaign
 */
class NewsletterSubscriber extends Model
{
    use Auditable;

    protected $fillable = ['first_name', 'topics'];

    /** Personal data and token hashes are never copied into the audit log. @return list<string> */
    public function auditRedacted(): array
    {
        return ['email', 'first_name', 'confirm_token_hash', 'manage_token_hash', 'manage_token'];
    }

    protected $attributes = ['status' => 'pending'];

    protected $hidden = ['confirm_token_hash', 'manage_token_hash', 'manage_token'];

    protected function casts(): array
    {
        return ['topics' => 'array', 'status' => SubscriberStatus::class, 'consent_at' => 'datetime', 'confirmed_at' => 'datetime',
            'unsubscribed_at' => 'datetime', 'confirm_expires_at' => 'datetime', 'confirmation_sent_at' => 'datetime', 'is_fixture' => 'boolean',
            'manage_token' => 'encrypted'];
    }

    /** @param Builder<NewsletterSubscriber> $q */
    public function scopeSubscribed(Builder $q): void
    {
        $q->where('status', SubscriberStatus::Subscribed);
    }

    /** A masked address for screens and preference pages: j***@example.test. */
    public function maskedEmail(): string
    {
        [$local, $domain] = array_pad(explode('@', $this->email, 2), 2, '');

        return mb_substr($local, 0, 1).'***@'.$domain;
    }

    /** @return BelongsTo<Campaign, $this> */
    public function campaign(): BelongsTo
    {
        return $this->belongsTo(Campaign::class, 'marketing_campaign_id');
    }

    /** @return HasMany<SubscriptionEvent, $this> */
    public function events(): HasMany
    {
        return $this->hasMany(SubscriptionEvent::class)->orderByDesc('created_at')->orderByDesc('id');
    }
}

<?php

namespace App\Modules\Marketing\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One recipient of one campaign: unique per (campaign, subscriber), which makes sending idempotent.
 * States are kept distinct (spec §30): queued is not accepted, accepted is not delivered.
 *
 * @property int $id
 * @property int $email_campaign_id
 * @property ?int $newsletter_subscriber_id
 * @property string $status queued|accepted|delivered|bounced|complained|skipped|failed
 * @property ?string $skip_reason
 * @property ?string $provider_message_id
 * @property int $attempts
 * @property ?Carbon $queued_at
 * @property ?Carbon $accepted_at
 * @property ?Carbon $delivered_at
 * @property ?Carbon $bounced_at
 * @property ?Carbon $complained_at
 * @property-read EmailCampaign $campaign
 * @property-read ?NewsletterSubscriber $subscriber
 */
class EmailCampaignRecipient extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['queued_at' => 'datetime', 'accepted_at' => 'datetime', 'delivered_at' => 'datetime', 'bounced_at' => 'datetime', 'complained_at' => 'datetime'];
    }

    /** @return BelongsTo<EmailCampaign, $this> */
    public function campaign(): BelongsTo
    {
        return $this->belongsTo(EmailCampaign::class, 'email_campaign_id');
    }

    /** @return BelongsTo<NewsletterSubscriber, $this> */
    public function subscriber(): BelongsTo
    {
        return $this->belongsTo(NewsletterSubscriber::class, 'newsletter_subscriber_id');
    }
}

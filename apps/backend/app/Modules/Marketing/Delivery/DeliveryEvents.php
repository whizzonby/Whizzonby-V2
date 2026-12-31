<?php

namespace App\Modules\Marketing\Delivery;

use App\Modules\Marketing\Enums\SubscriberStatus;
use App\Modules\Marketing\Models\EmailCampaignRecipient;
use App\Modules\Marketing\Models\EmailDeliveryEvent;
use App\Modules\Marketing\Newsletter;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Applies a verified SES notification (spec §29–§30). Each SNS MessageId is stored once, so a
 * replayed or duplicated notification changes nothing. Permanent bounces and complaints stop the
 * subscriber and add a hashed suppression; transient bounces are only recorded.
 */
class DeliveryEvents
{
    public function __construct(private readonly Newsletter $newsletter) {}

    /** @param array<string,mixed> $sns @return string what happened */
    public function handle(array $sns): string
    {
        $payload = json_decode((string) ($sns['Message'] ?? ''), true);
        if (! is_array($payload)) {
            return 'ignored: not an SES notification';
        }
        $type = strtolower((string) ($payload['notificationType'] ?? $payload['eventType'] ?? ''));
        $messageId = (string) ($payload['mail']['messageId'] ?? '');
        $bounceType = $payload['bounce']['bounceType'] ?? null;
        $eventType = match ($type) {
            'delivery' => 'delivery', 'bounce' => 'bounce', 'complaint' => 'complaint', 'reject' => 'reject', default => 'other',
        };

        try {
            return DB::transaction(function () use ($sns, $eventType, $messageId, $bounceType, $payload) {
                $recipient = $messageId !== '' ? EmailCampaignRecipient::query()->lockForUpdate()->where('provider_message_id', $messageId)->first() : null;
                EmailDeliveryEvent::query()->create([
                    'provider' => 'ses', 'provider_event_id' => (string) $sns['MessageId'], 'event_type' => $eventType,
                    'provider_message_id' => $messageId ?: null, 'bounce_type' => is_string($bounceType) ? mb_substr($bounceType, 0, 32) : null,
                    'email_campaign_recipient_id' => $recipient?->id,
                    'occurred_at' => isset($payload['mail']['timestamp']) ? Carbon::parse((string) $payload['mail']['timestamp']) : now(),
                ]);
                if ($recipient === null) {
                    return "recorded {$eventType} (no matching campaign message)";
                }
                match ($eventType) {
                    'delivery' => $recipient->forceFill(['status' => 'delivered', 'delivered_at' => now()])->save(),
                    'bounce' => $bounceType === 'Permanent' ? $this->stop($recipient, SubscriberStatus::Bounced, 'Hard bounce reported by the mail provider')
                        : $recipient->forceFill(['bounced_at' => now()])->save(),
                    'complaint' => $this->stop($recipient, SubscriberStatus::Complained, 'Complaint reported by the mail provider'),
                    default => null,
                };

                return "applied {$eventType}";
            });
        } catch (UniqueConstraintViolationException) {
            return 'duplicate: already processed';
        }
    }

    private function stop(EmailCampaignRecipient $r, SubscriberStatus $status, string $detail): void
    {
        $r->forceFill(['status' => $status === SubscriberStatus::Bounced ? 'bounced' : 'complained',
            $status === SubscriberStatus::Bounced ? 'bounced_at' : 'complained_at' => now()])->save();
        if ($r->subscriber !== null) {
            $this->newsletter->providerStop($r->subscriber, $status, $detail);
        }
    }
}

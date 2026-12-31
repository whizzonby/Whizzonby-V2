<?php

namespace App\Modules\Marketing\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A provider notification (Amazon SES via SNS), stored once per provider event id, so a replayed or
 * duplicated notification is ignored.
 *
 * @property int $id
 * @property string $provider
 * @property string $provider_event_id
 * @property string $event_type
 * @property ?string $provider_message_id
 * @property ?string $bounce_type
 * @property ?int $email_campaign_recipient_id
 * @property ?Carbon $occurred_at
 * @property bool $is_fixture
 */
class EmailDeliveryEvent extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['occurred_at' => 'datetime', 'is_fixture' => 'boolean'];
    }
}

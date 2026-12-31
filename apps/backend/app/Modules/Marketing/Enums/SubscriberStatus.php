<?php

namespace App\Modules\Marketing\Enums;

/** Newsletter subscriber status (spec §22). Only Subscribed is eligible for marketing. */
enum SubscriberStatus: string
{
    use Labels;

    case Pending = 'pending';
    case Subscribed = 'subscribed';
    case Unsubscribed = 'unsubscribed';
    case Suppressed = 'suppressed';
    case Bounced = 'bounced';
    case Complained = 'complained';
    case Archived = 'archived';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Pending confirmation', self::Subscribed => 'Subscribed', self::Unsubscribed => 'Unsubscribed',
            self::Suppressed => 'Suppressed', self::Bounced => 'Bounced', self::Complained => 'Complained', self::Archived => 'Archived',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Subscribed => 'success', self::Pending => 'warning', self::Bounced, self::Complained, self::Suppressed => 'danger',
            self::Unsubscribed, self::Archived => 'gray',
        };
    }
}

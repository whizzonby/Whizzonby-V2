<?php

namespace App\Modules\Marketing\Enums;

/** Email campaign status (spec §26). Sending needs approval and a separate send permission. */
enum EmailCampaignStatus: string
{
    use Labels;

    case Draft = 'draft';
    case InReview = 'in_review';
    case Approved = 'approved';
    case Scheduled = 'scheduled';
    case Sending = 'sending';
    case Sent = 'sent';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Draft', self::InReview => 'In review', self::Approved => 'Approved', self::Scheduled => 'Scheduled',
            self::Sending => 'Sending', self::Sent => 'Sent', self::Cancelled => 'Cancelled',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Sent => 'success', self::Approved, self::Scheduled, self::Sending => 'info', self::InReview => 'warning',
            self::Cancelled => 'danger', self::Draft => 'gray',
        };
    }

    public function isEditable(): bool
    {
        return in_array($this, [self::Draft, self::InReview], true);
    }
}

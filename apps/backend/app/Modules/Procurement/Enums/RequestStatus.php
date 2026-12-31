<?php

namespace App\Modules\Procurement\Enums;

/** Restricted document request workflow (spec §15). */
enum RequestStatus: string
{
    use HasOptions;

    case Pending = 'pending';
    case Approved = 'approved';
    case Declined = 'declined';
    case Revoked = 'revoked';
    case Spam = 'spam';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Pending review',
            self::Approved => 'Approved',
            self::Declined => 'Declined',
            self::Revoked => 'Access revoked',
            self::Spam => 'Spam',
        };
    }
}

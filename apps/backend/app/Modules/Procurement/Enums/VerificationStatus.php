<?php

namespace App\Modules\Procurement\Enums;

/** Whether an authorised person has checked the evidence for a record. */
enum VerificationStatus: string
{
    use HasOptions;

    case Unverified = 'unverified';
    case Verified = 'verified';

    public function label(): string
    {
        return match ($this) {
            self::Unverified => 'Unverified',
            self::Verified => 'Verified',
        };
    }
}

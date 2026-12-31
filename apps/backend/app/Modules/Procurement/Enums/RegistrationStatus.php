<?php

namespace App\Modules\Procurement\Enums;

/** Supplier registration status (spec §18). Only Registered + verified + public appears on the website. */
enum RegistrationStatus: string
{
    use HasOptions;

    case NotStarted = 'not_started';
    case InPreparation = 'in_preparation';
    case Submitted = 'submitted';
    case UnderReview = 'under_review';
    case Registered = 'registered';
    case Expired = 'expired';
    case Rejected = 'rejected';
    case NotApplicable = 'not_applicable';

    public function label(): string
    {
        return match ($this) {
            self::NotStarted => 'Not started',
            self::InPreparation => 'In preparation',
            self::Submitted => 'Submitted',
            self::UnderReview => 'Under review',
            self::Registered => 'Registered',
            self::Expired => 'Expired',
            self::Rejected => 'Rejected',
            self::NotApplicable => 'Not applicable',
        };
    }
}

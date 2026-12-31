<?php

namespace App\Modules\Procurement\Enums;

/** Internal preparation status (spec §21). Not a compliance or eligibility score. */
enum ReadinessStatus: string
{
    use HasOptions;

    case Missing = 'missing';
    case InPreparation = 'in_preparation';
    case AwaitingReview = 'awaiting_review';
    case Verified = 'verified';
    case ExpiringSoon = 'expiring_soon';
    case Expired = 'expired';
    case NotApplicable = 'not_applicable';

    public function label(): string
    {
        return match ($this) {
            self::Missing => 'Missing',
            self::InPreparation => 'In preparation',
            self::AwaitingReview => 'Awaiting review',
            self::Verified => 'Verified',
            self::ExpiringSoon => 'Expiring soon',
            self::Expired => 'Expired',
            self::NotApplicable => 'Not applicable',
        };
    }
}

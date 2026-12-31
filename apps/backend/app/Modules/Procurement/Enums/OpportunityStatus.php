<?php

namespace App\Modules\Procurement\Enums;

/** Opportunity lifecycle (spec §29). Submitted and Awarded need explicit authorisation. */
enum OpportunityStatus: string
{
    use HasOptions;

    case Identified = 'identified';
    case UnderReview = 'under_review';
    case Qualification = 'qualification';
    case GoNoGo = 'go_no_go';
    case PreparingResponse = 'preparing_response';
    case Submitted = 'submitted';
    case Clarification = 'clarification';
    case Awarded = 'awarded';
    case Unsuccessful = 'unsuccessful';
    case Withdrawn = 'withdrawn';
    case Archived = 'archived';

    public function label(): string
    {
        return match ($this) {
            self::Identified => 'Identified',
            self::UnderReview => 'Under review',
            self::Qualification => 'Qualification',
            self::GoNoGo => 'Go / no-go decision',
            self::PreparingResponse => 'Preparing response',
            self::Submitted => 'Submitted',
            self::Clarification => 'Clarification',
            self::Awarded => 'Awarded',
            self::Unsuccessful => 'Unsuccessful',
            self::Withdrawn => 'Withdrawn',
            self::Archived => 'Archived',
        };
    }
}

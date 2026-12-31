<?php

namespace App\Modules\Marketing\Enums;

/** Campaign landing page status: only Published pages are public. */
enum LandingPageStatus: string
{
    use Labels;

    case Draft = 'draft';
    case InReview = 'in_review';
    case Approved = 'approved';
    case Published = 'published';
    case Archived = 'archived';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Draft', self::InReview => 'In review', self::Approved => 'Approved',
            self::Published => 'Published', self::Archived => 'Archived',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Published => 'success', self::Approved => 'info', self::InReview => 'warning', self::Draft, self::Archived => 'gray',
        };
    }
}

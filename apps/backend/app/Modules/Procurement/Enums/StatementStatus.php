<?php

namespace App\Modules\Procurement\Enums;

/** Capability statement lifecycle (spec §24). */
enum StatementStatus: string
{
    use HasOptions;

    case Draft = 'draft';
    case InReview = 'in_review';
    case Approved = 'approved';
    case Published = 'published';
    case NeedsReview = 'needs_review';
    case Withdrawn = 'withdrawn';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Draft',
            self::InReview => 'In review',
            self::Approved => 'Approved',
            self::Published => 'Published',
            self::NeedsReview => 'Needs review: source data changed',
            self::Withdrawn => 'Withdrawn',
        };
    }
}

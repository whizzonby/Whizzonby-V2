<?php

namespace App\Modules\Procurement\Enums;

/** Lifecycle of one immutable document version (spec §13). */
enum VersionStatus: string
{
    use HasOptions;

    case Draft = 'draft';
    case InReview = 'in_review';
    case Returned = 'returned';
    case Approved = 'approved';
    case Published = 'published';
    case Superseded = 'superseded';
    case Withdrawn = 'withdrawn';
    case Expired = 'expired';
    case Archived = 'archived';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Draft',
            self::InReview => 'In review',
            self::Returned => 'Returned for revision',
            self::Approved => 'Approved',
            self::Published => 'Published',
            self::Superseded => 'Superseded',
            self::Withdrawn => 'Withdrawn',
            self::Expired => 'Expired',
            self::Archived => 'Archived',
        };
    }
}

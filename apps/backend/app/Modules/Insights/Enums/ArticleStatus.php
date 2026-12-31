<?php

namespace App\Modules\Insights\Enums;

/**
 * Editorial status of an article's working copy (spec §12). Whether the article is visible to the
 * public is separate: it depends on its live version (ADR-047).
 */
enum ArticleStatus: string
{
    case Draft = 'draft';
    case InReview = 'in_review';
    case Returned = 'returned';
    case Approved = 'approved';
    case Scheduled = 'scheduled';
    case Published = 'published';
    case Withdrawn = 'withdrawn';
    case Archived = 'archived';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Draft',
            self::InReview => 'In review',
            self::Returned => 'Returned for revision',
            self::Approved => 'Approved',
            self::Scheduled => 'Scheduled',
            self::Published => 'Published',
            self::Withdrawn => 'Withdrawn',
            self::Archived => 'Archived',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Published => 'success',
            self::Approved, self::Scheduled => 'info',
            self::InReview => 'warning',
            self::Returned, self::Withdrawn => 'danger',
            self::Draft, self::Archived => 'gray',
        };
    }

    /** Statuses in which the working copy may be edited. */
    public function isEditable(): bool
    {
        return in_array($this, [self::Draft, self::Returned, self::Approved, self::Scheduled, self::Published, self::Withdrawn], true);
    }

    /** @return array<string,string> */
    public static function options(): array
    {
        $out = [];
        foreach (self::cases() as $c) {
            $out[$c->value] = $c->label();
        }

        return $out;
    }
}

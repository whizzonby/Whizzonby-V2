<?php

namespace App\Modules\Marketing\Enums;

/** Marketing campaign status (spec §25). Tracking only: nothing is executed externally. */
enum CampaignStatus: string
{
    use Labels;

    case Draft = 'draft';
    case Planned = 'planned';
    case InReview = 'in_review';
    case Approved = 'approved';
    case Active = 'active';
    case Paused = 'paused';
    case Completed = 'completed';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Draft', self::Planned => 'Planned', self::InReview => 'In review', self::Approved => 'Approved',
            self::Active => 'Active', self::Paused => 'Paused', self::Completed => 'Completed', self::Cancelled => 'Cancelled',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Active => 'success', self::Approved, self::Planned => 'info', self::InReview, self::Paused => 'warning',
            self::Cancelled => 'danger', self::Draft, self::Completed => 'gray',
        };
    }

    /** @return list<self> */
    public function next(): array
    {
        return match ($this) {
            self::Draft => [self::Planned, self::InReview, self::Cancelled],
            self::Planned => [self::InReview, self::Draft, self::Cancelled],
            self::InReview => [self::Approved, self::Draft],
            self::Approved => [self::Active, self::Cancelled],
            self::Active => [self::Paused, self::Completed],
            self::Paused => [self::Active, self::Completed, self::Cancelled],
            self::Completed, self::Cancelled => [],
        };
    }
}

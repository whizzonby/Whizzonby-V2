<?php

namespace App\Modules\Commercial\Enums;

/** Units for quotation lines. */
enum QuotationUnit: string
{
    use HasOptions;

    case Fixed = 'fixed';
    case Hour = 'hour';
    case Day = 'day';
    case Month = 'month';
    case Milestone = 'milestone';
    case Item = 'item';

    public function label(): string
    {
        return match ($this) {
            self::Fixed => 'Fixed price',
            self::Hour => 'Hour',
            self::Day => 'Day',
            self::Month => 'Month',
            self::Milestone => 'Milestone',
            self::Item => 'Item',
        };
    }
}

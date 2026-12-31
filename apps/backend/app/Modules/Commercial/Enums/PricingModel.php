<?php

namespace App\Modules\Commercial\Enums;

/** Pricing models (spec §26). */
enum PricingModel: string
{
    use HasOptions;

    case Fixed = 'fixed';
    case Hourly = 'hourly';
    case Daily = 'daily';
    case MonthlyRetainer = 'monthly_retainer';
    case Milestone = 'milestone';
    case Recurring = 'recurring';

    public function label(): string
    {
        return match ($this) {
            self::Fixed => 'Fixed project price',
            self::Hourly => 'Hourly rate',
            self::Daily => 'Daily rate',
            self::MonthlyRetainer => 'Monthly retainer',
            self::Milestone => 'Milestone-based pricing',
            self::Recurring => 'Recurring service charge',
        };
    }
}

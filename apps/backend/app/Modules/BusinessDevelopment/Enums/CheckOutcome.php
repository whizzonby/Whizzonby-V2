<?php

namespace App\Modules\BusinessDevelopment\Enums;

/** Outcome of a qualification criterion. */
enum CheckOutcome: string
{
    use HasOptions;

    case Met = 'met';
    case NotMet = 'not_met';
    case Unknown = 'unknown';
    case NotApplicable = 'not_applicable';

    public function label(): string
    {
        return match ($this) {
            self::Met => 'Met',
            self::NotMet => 'Not met',
            self::Unknown => 'Unknown',
            self::NotApplicable => 'Not applicable',
        };
    }

    /** Filament badge colour. The label always carries the meaning; colour is secondary. */
    public function color(): string
    {
        return match ($this) {
            self::Met => 'success',
            self::NotMet => 'danger',
            self::Unknown => 'warning',
            self::NotApplicable => 'gray',
        };
    }
}

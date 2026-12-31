<?php

namespace App\Modules\Procurement\Enums;

/** Qualification checklist outcome (spec §30). */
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
}

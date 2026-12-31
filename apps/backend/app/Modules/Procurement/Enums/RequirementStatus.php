<?php

namespace App\Modules\Procurement\Enums;

/** Progress on one tender requirement. Never set automatically to Met (spec §31). */
enum RequirementStatus: string
{
    use HasOptions;

    case NotStarted = 'not_started';
    case InProgress = 'in_progress';
    case Met = 'met';
    case NotMet = 'not_met';
    case Unknown = 'unknown';
    case NotApplicable = 'not_applicable';

    public function label(): string
    {
        return match ($this) {
            self::NotStarted => 'Not started',
            self::InProgress => 'In progress',
            self::Met => 'Met',
            self::NotMet => 'Not met',
            self::Unknown => 'Unknown',
            self::NotApplicable => 'Not applicable',
        };
    }
}

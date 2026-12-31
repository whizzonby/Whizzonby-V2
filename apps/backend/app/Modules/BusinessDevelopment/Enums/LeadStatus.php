<?php

namespace App\Modules\BusinessDevelopment\Enums;

/** Lead lifecycle (spec §11). */
enum LeadStatus: string
{
    use HasOptions;

    case New = 'new';
    case Contacted = 'contacted';
    case Qualifying = 'qualifying';
    case Qualified = 'qualified';
    case Disqualified = 'disqualified';
    case Converted = 'converted';
    case Archived = 'archived';

    public function label(): string
    {
        return match ($this) {
            self::New => 'New',
            self::Contacted => 'Contacted',
            self::Qualifying => 'Qualifying',
            self::Qualified => 'Qualified',
            self::Disqualified => 'Disqualified',
            self::Converted => 'Converted',
            self::Archived => 'Archived',
        };
    }

    /** Filament badge colour. The label always carries the meaning; colour is secondary. */
    public function color(): string
    {
        return match ($this) {
            self::New => 'info',
            self::Contacted => 'info',
            self::Qualifying => 'warning',
            self::Qualified => 'success',
            self::Disqualified => 'gray',
            self::Converted => 'success',
            self::Archived => 'gray',
        };
    }
}

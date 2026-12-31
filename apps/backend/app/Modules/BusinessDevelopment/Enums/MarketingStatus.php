<?php

namespace App\Modules\BusinessDevelopment\Enums;

/** Direct-marketing permission. Unknown is never treated as consent. */
enum MarketingStatus: string
{
    use HasOptions;

    case Unknown = 'unknown';
    case OptedIn = 'opted_in';
    case OptedOut = 'opted_out';

    public function label(): string
    {
        return match ($this) {
            self::Unknown => 'Unknown (no consent recorded)',
            self::OptedIn => 'Opted in',
            self::OptedOut => 'Opted out',
        };
    }

    /** Filament badge colour. The label always carries the meaning; colour is secondary. */
    public function color(): string
    {
        return match ($this) {
            self::Unknown => 'gray',
            self::OptedIn => 'success',
            self::OptedOut => 'danger',
        };
    }
}

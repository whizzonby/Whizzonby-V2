<?php

namespace App\Modules\BusinessDevelopment\Enums;

/** Where the relationship stands. "Client" needs a real engagement, never an aspiration. */
enum RelationshipStatus: string
{
    use HasOptions;

    case Prospect = 'prospect';
    case Engaged = 'engaged';
    case Client = 'client';
    case FormerClient = 'former_client';
    case Inactive = 'inactive';

    public function label(): string
    {
        return match ($this) {
            self::Prospect => 'Prospect',
            self::Engaged => 'In discussion',
            self::Client => 'Client',
            self::FormerClient => 'Former client',
            self::Inactive => 'Inactive',
        };
    }

    /** Filament badge colour. The label always carries the meaning; colour is secondary. */
    public function color(): string
    {
        return match ($this) {
            self::Prospect => 'gray',
            self::Engaged => 'info',
            self::Client => 'success',
            self::FormerClient => 'gray',
            self::Inactive => 'gray',
        };
    }
}

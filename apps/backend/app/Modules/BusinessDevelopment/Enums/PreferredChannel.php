<?php

namespace App\Modules\BusinessDevelopment\Enums;

/** How a contact prefers to be contacted. */
enum PreferredChannel: string
{
    use HasOptions;

    case Email = 'email';
    case Phone = 'phone';
    case Meeting = 'meeting';
    case None = 'none';

    public function label(): string
    {
        return match ($this) {
            self::Email => 'Email',
            self::Phone => 'Telephone',
            self::Meeting => 'Meeting',
            self::None => 'No preference',
        };
    }
}

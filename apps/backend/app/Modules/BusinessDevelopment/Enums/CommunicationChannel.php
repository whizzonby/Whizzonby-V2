<?php

namespace App\Modules\BusinessDevelopment\Enums;

/** Channel of a recorded communication. */
enum CommunicationChannel: string
{
    use HasOptions;

    case Email = 'email';
    case Phone = 'phone';
    case Meeting = 'meeting';
    case Letter = 'letter';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Email => 'Email',
            self::Phone => 'Telephone',
            self::Meeting => 'Meeting',
            self::Letter => 'Letter',
            self::Other => 'Other',
        };
    }
}

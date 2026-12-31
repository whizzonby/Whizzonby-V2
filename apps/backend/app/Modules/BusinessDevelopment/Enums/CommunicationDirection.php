<?php

namespace App\Modules\BusinessDevelopment\Enums;

/** Direction of a recorded communication. */
enum CommunicationDirection: string
{
    use HasOptions;

    case Inbound = 'inbound';
    case Outbound = 'outbound';

    public function label(): string
    {
        return match ($this) {
            self::Inbound => 'Incoming',
            self::Outbound => 'Outgoing',
        };
    }
}

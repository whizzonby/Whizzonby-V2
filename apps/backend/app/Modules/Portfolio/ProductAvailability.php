<?php

namespace App\Modules\Portfolio;

/** What a visitor can actually do with a product today. Never implies commercial availability for research. */
enum ProductAvailability: string
{
    case Available = 'available';
    case Beta = 'beta';
    case PrivatePilot = 'private_pilot';
    case InDevelopment = 'in_development';
    case Research = 'research';
    case Discontinued = 'discontinued';

    public function label(): string
    {
        return match ($this) {
            self::Available => 'Available',
            self::Beta => 'In beta',
            self::PrivatePilot => 'Private pilot',
            self::InDevelopment => 'In development',
            self::Research => 'Research only (not available)',
            self::Discontinued => 'Discontinued',
        };
    }

    /** @return array<string,string> */
    public static function options(): array
    {
        return array_combine(
            array_map(fn (self $c) => $c->value, self::cases()),
            array_map(fn (self $c) => $c->label(), self::cases()),
        );
    }
}

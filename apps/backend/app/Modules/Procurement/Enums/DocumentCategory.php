<?php

namespace App\Modules\Procurement\Enums;

/** Procurement document library categories (spec §11). */
enum DocumentCategory: string
{
    use HasOptions;

    case Corporate = 'corporate';
    case Technical = 'technical';
    case Policy = 'policy';
    case Assurance = 'assurance';

    public function label(): string
    {
        return match ($this) {
            self::Corporate => 'Corporate',
            self::Technical => 'Technical',
            self::Policy => 'Policies',
            self::Assurance => 'Assurance',
        };
    }
}

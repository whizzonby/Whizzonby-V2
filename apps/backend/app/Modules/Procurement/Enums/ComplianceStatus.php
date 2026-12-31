<?php

namespace App\Modules\Procurement\Enums;

/** Compliance topic publication state. */
enum ComplianceStatus: string
{
    use HasOptions;

    case Draft = 'draft';
    case Approved = 'approved';
    case Published = 'published';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Draft',
            self::Approved => 'Approved',
            self::Published => 'Published',
        };
    }
}

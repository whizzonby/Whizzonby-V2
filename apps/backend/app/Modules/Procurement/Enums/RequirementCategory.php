<?php

namespace App\Modules\Procurement\Enums;

/** Tender requirement categories (spec §31). */
enum RequirementCategory: string
{
    use HasOptions;

    case Corporate = 'corporate';
    case Financial = 'financial';
    case Technical = 'technical';
    case Legal = 'legal';
    case Security = 'security';
    case Insurance = 'insurance';
    case Experience = 'experience';
    case Personnel = 'personnel';
    case Commercial = 'commercial';
    case Submission = 'submission';

    public function label(): string
    {
        return match ($this) {
            self::Corporate => 'Corporate',
            self::Financial => 'Financial',
            self::Technical => 'Technical',
            self::Legal => 'Legal',
            self::Security => 'Security',
            self::Insurance => 'Insurance',
            self::Experience => 'Experience',
            self::Personnel => 'Personnel',
            self::Commercial => 'Commercial',
            self::Submission => 'Submission',
        };
    }
}

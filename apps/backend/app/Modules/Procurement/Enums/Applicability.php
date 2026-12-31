<?php

namespace App\Modules\Procurement\Enums;

/** Whether a readiness requirement applies to Whizzonby. */
enum Applicability: string
{
    use HasOptions;

    case Applicable = 'applicable';
    case UnderAssessment = 'under_assessment';
    case NotApplicable = 'not_applicable';

    public function label(): string
    {
        return match ($this) {
            self::Applicable => 'Applicable',
            self::UnderAssessment => 'Under assessment',
            self::NotApplicable => 'Not applicable',
        };
    }
}

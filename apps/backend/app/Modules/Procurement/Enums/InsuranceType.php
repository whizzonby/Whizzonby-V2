<?php

namespace App\Modules\Procurement\Enums;

/** Insurance types (spec §20). None is assumed to be mandatory. */
enum InsuranceType: string
{
    use HasOptions;

    case ProfessionalIndemnity = 'professional_indemnity';
    case PublicLiability = 'public_liability';
    case EmployersLiability = 'employers_liability';
    case Cyber = 'cyber';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::ProfessionalIndemnity => 'Professional indemnity',
            self::PublicLiability => 'Public liability',
            self::EmployersLiability => 'Employers\' liability',
            self::Cyber => 'Cyber insurance',
            self::Other => 'Other business insurance',
        };
    }
}

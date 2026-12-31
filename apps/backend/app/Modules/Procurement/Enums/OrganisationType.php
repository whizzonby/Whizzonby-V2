<?php

namespace App\Modules\Procurement\Enums;

/** Procurement enquiry organisation types (spec §26). */
enum OrganisationType: string
{
    use HasOptions;

    case GovernmentDepartment = 'government_department';
    case LocalAuthority = 'local_authority';
    case Ngo = 'ngo';
    case InternationalDevelopment = 'international_development';
    case Education = 'education';
    case Healthcare = 'healthcare';
    case PrivateSector = 'private_sector';
    case TechnologyContractor = 'technology_contractor';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::GovernmentDepartment => 'Government department',
            self::LocalAuthority => 'Local authority',
            self::Ngo => 'NGO',
            self::InternationalDevelopment => 'International development organisation',
            self::Education => 'Educational institution',
            self::Healthcare => 'Healthcare organisation',
            self::PrivateSector => 'Private-sector organisation',
            self::TechnologyContractor => 'Technology contractor',
            self::Other => 'Other',
        };
    }
}

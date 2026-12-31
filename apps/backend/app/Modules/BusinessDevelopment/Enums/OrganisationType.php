<?php

namespace App\Modules\BusinessDevelopment\Enums;

/** What kind of organisation this is. */
enum OrganisationType: string
{
    use HasOptions;

    case GovernmentDepartment = 'government_department';
    case LocalAuthority = 'local_authority';
    case Ngo = 'ngo';
    case DevelopmentOrganisation = 'development_organisation';
    case University = 'university';
    case Healthcare = 'healthcare';
    case TechnologyCompany = 'technology_company';
    case CommercialBusiness = 'commercial_business';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::GovernmentDepartment => 'Government department',
            self::LocalAuthority => 'Local authority',
            self::Ngo => 'NGO',
            self::DevelopmentOrganisation => 'International development organisation',
            self::University => 'University or college',
            self::Healthcare => 'Healthcare organisation',
            self::TechnologyCompany => 'Technology company',
            self::CommercialBusiness => 'Commercial business',
            self::Other => 'Other',
        };
    }
}

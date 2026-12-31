<?php

namespace App\Modules\BusinessDevelopment\Enums;

/** Commercial opportunity type (spec §13). */
enum OpportunityType: string
{
    use HasOptions;

    case DirectEngagement = 'direct_engagement';
    case Consultancy = 'consultancy';
    case SoftwareDevelopment = 'software_development';
    case CloudInfrastructure = 'cloud_infrastructure';
    case Cybersecurity = 'cybersecurity';
    case ManagedServices = 'managed_services';
    case Subcontracting = 'subcontracting';
    case Partnership = 'partnership';
    case Procurement = 'procurement';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::DirectEngagement => 'Direct commercial engagement',
            self::Consultancy => 'Consultancy',
            self::SoftwareDevelopment => 'Software development',
            self::CloudInfrastructure => 'Cloud infrastructure',
            self::Cybersecurity => 'Cybersecurity',
            self::ManagedServices => 'Managed services',
            self::Subcontracting => 'Subcontracting',
            self::Partnership => 'Partnership',
            self::Procurement => 'Procurement opportunity',
            self::Other => 'Other',
        };
    }
}

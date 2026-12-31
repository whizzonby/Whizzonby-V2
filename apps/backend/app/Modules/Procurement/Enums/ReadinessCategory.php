<?php

namespace App\Modules\Procurement\Enums;

/** Procurement readiness requirement categories (spec §21). */
enum ReadinessCategory: string
{
    use HasOptions;

    case CorporateInformation = 'corporate_information';
    case SupplierRegistrations = 'supplier_registrations';
    case Insurance = 'insurance';
    case Certifications = 'certifications';
    case InformationSecurity = 'information_security';
    case DataProtection = 'data_protection';
    case BusinessContinuity = 'business_continuity';
    case EngineeringQuality = 'engineering_quality';
    case Accessibility = 'accessibility';
    case SocialValue = 'social_value';
    case Environmental = 'environmental';
    case Financial = 'financial';
    case CaseStudies = 'case_studies';
    case CapabilityStatements = 'capability_statements';
    case ProcurementContacts = 'procurement_contacts';

    public function label(): string
    {
        return match ($this) {
            self::CorporateInformation => 'Corporate information',
            self::SupplierRegistrations => 'Supplier registrations',
            self::Insurance => 'Insurance',
            self::Certifications => 'Certifications',
            self::InformationSecurity => 'Information security',
            self::DataProtection => 'Data protection',
            self::BusinessContinuity => 'Business continuity',
            self::EngineeringQuality => 'Engineering quality',
            self::Accessibility => 'Accessibility',
            self::SocialValue => 'Social value',
            self::Environmental => 'Environmental commitments',
            self::Financial => 'Financial documentation',
            self::CaseStudies => 'Verified case studies',
            self::CapabilityStatements => 'Capability statements',
            self::ProcurementContacts => 'Procurement contacts',
        };
    }
}

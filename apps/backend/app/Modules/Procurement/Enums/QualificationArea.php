<?php

namespace App\Modules\Procurement\Enums;

/** Bid qualification evaluation areas (spec §30). */
enum QualificationArea: string
{
    use HasOptions;

    case CompanyEligibility = 'company_eligibility';
    case TechnicalCapability = 'technical_capability';
    case Certifications = 'certifications';
    case Insurance = 'insurance';
    case Geography = 'geography';
    case FinancialStanding = 'financial_standing';
    case Experience = 'experience';
    case Personnel = 'personnel';
    case Capacity = 'capacity';
    case Deadline = 'deadline';
    case ContractTerms = 'contract_terms';
    case Commercial = 'commercial';
    case Partnership = 'partnership';
    case Security = 'security';
    case DataProtection = 'data_protection';

    public function label(): string
    {
        return match ($this) {
            self::CompanyEligibility => 'Company eligibility',
            self::TechnicalCapability => 'Relevant technical capabilities',
            self::Certifications => 'Mandatory certifications',
            self::Insurance => 'Insurance requirements',
            self::Geography => 'Geographic requirements',
            self::FinancialStanding => 'Financial standing',
            self::Experience => 'Relevant engineering experience',
            self::Personnel => 'Required personnel',
            self::Capacity => 'Delivery capacity',
            self::Deadline => 'Submission deadline',
            self::ContractTerms => 'Contract terms',
            self::Commercial => 'Commercial feasibility',
            self::Partnership => 'Partnership requirements',
            self::Security => 'Security requirements',
            self::DataProtection => 'Data protection requirements',
        };
    }
}

<?php

namespace App\Modules\Procurement\Enums;

/** What a procurement enquiry is about. */
enum RequirementType: string
{
    use HasOptions;

    case TenderOpportunity = 'tender_opportunity';
    case PreMarketEngagement = 'pre_market_engagement';
    case DirectRequirement = 'direct_requirement';
    case Subcontracting = 'subcontracting';
    case SupplierInformation = 'supplier_information';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::TenderOpportunity => 'A live tender or quotation',
            self::PreMarketEngagement => 'Pre-market engagement or market research',
            self::DirectRequirement => 'A direct requirement (no formal tender yet)',
            self::Subcontracting => 'Subcontracting or teaming',
            self::SupplierInformation => 'Supplier information request',
            self::Other => 'Other',
        };
    }
}

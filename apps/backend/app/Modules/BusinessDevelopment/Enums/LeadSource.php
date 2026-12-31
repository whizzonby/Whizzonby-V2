<?php

namespace App\Modules\BusinessDevelopment\Enums;

/** Where a lead or organisation came from. */
enum LeadSource: string
{
    use HasOptions;

    case WebsiteEnquiry = 'website_enquiry';
    case ProcurementEnquiry = 'procurement_enquiry';
    case Referral = 'referral';
    case ExistingRelationship = 'existing_relationship';
    case Partnership = 'partnership';
    case ManualProspecting = 'manual_prospecting';
    case NetworkingEvent = 'networking_event';
    case PublicTender = 'public_tender';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::WebsiteEnquiry => 'Website enquiry',
            self::ProcurementEnquiry => 'Procurement enquiry',
            self::Referral => 'Referral',
            self::ExistingRelationship => 'Existing relationship',
            self::Partnership => 'Partnership',
            self::ManualProspecting => 'Manual prospecting',
            self::NetworkingEvent => 'Networking event',
            self::PublicTender => 'Public tender opportunity',
            self::Other => 'Other',
        };
    }
}

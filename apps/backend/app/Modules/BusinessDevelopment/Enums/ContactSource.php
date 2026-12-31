<?php

namespace App\Modules\BusinessDevelopment\Enums;

/** Where contact details were obtained (recorded for data protection). */
enum ContactSource: string
{
    use HasOptions;

    case WebsiteEnquiry = 'website_enquiry';
    case ProcurementEnquiry = 'procurement_enquiry';
    case DirectIntroduction = 'direct_introduction';
    case Referral = 'referral';
    case Event = 'event';
    case PublicBusinessSource = 'public_business_source';
    case ExistingRelationship = 'existing_relationship';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::WebsiteEnquiry => 'Website enquiry',
            self::ProcurementEnquiry => 'Procurement enquiry',
            self::DirectIntroduction => 'Direct introduction',
            self::Referral => 'Referral',
            self::Event => 'Event or meeting',
            self::PublicBusinessSource => 'Public business source',
            self::ExistingRelationship => 'Existing relationship',
            self::Other => 'Other',
        };
    }
}

<?php

namespace App\Modules\BusinessDevelopment\Enums;

/** How Whizzonby relates to the organisation. An organisation can have several. */
enum RelationshipType: string
{
    use HasOptions;

    case ProspectiveClient = 'prospective_client';
    case Client = 'client';
    case GovernmentBuyer = 'government_buyer';
    case Partner = 'partner';
    case PrimeContractor = 'prime_contractor';
    case Supplier = 'supplier';
    case Subcontractor = 'subcontractor';
    case ReferralSource = 'referral_source';

    public function label(): string
    {
        return match ($this) {
            self::ProspectiveClient => 'Prospective client',
            self::Client => 'Client',
            self::GovernmentBuyer => 'Public-sector buyer',
            self::Partner => 'Partner',
            self::PrimeContractor => 'Prime contractor',
            self::Supplier => 'Supplier',
            self::Subcontractor => 'Subcontractor',
            self::ReferralSource => 'Referral source',
        };
    }
}

<?php

namespace App\Modules\BusinessDevelopment\Enums;

/** Partnership types (spec §21). */
enum PartnershipType: string
{
    use HasOptions;

    case TechnologyPartner = 'technology_partner';
    case PrimeContractor = 'prime_contractor';
    case Subcontractor = 'subcontractor';
    case DeliveryPartner = 'delivery_partner';
    case ReferralPartner = 'referral_partner';
    case ConsortiumParticipant = 'consortium_participant';
    case ResearchPartner = 'research_partner';
    case ImplementationPartner = 'implementation_partner';

    public function label(): string
    {
        return match ($this) {
            self::TechnologyPartner => 'Technology partner',
            self::PrimeContractor => 'Prime contractor',
            self::Subcontractor => 'Subcontractor',
            self::DeliveryPartner => 'Delivery partner',
            self::ReferralPartner => 'Referral partner',
            self::ConsortiumParticipant => 'Consortium participant',
            self::ResearchPartner => 'Research partner',
            self::ImplementationPartner => 'Implementation partner',
        };
    }
}

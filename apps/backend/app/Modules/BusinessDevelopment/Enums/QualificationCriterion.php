<?php

namespace App\Modules\BusinessDevelopment\Enums;

/** Commercial qualification checklist criteria (spec §16). */
enum QualificationCriterion: string
{
    use HasOptions;

    case Requirement = 'requirement';
    case TechnicalFit = 'technical_fit';
    case Budget = 'budget';
    case DecisionProcess = 'decision_process';
    case Timeline = 'timeline';
    case CommercialViability = 'commercial_viability';
    case Capacity = 'capacity';
    case Certifications = 'certifications';
    case ProcurementEligibility = 'procurement_eligibility';
    case Security = 'security';
    case Partnership = 'partnership';
    case LegalRisk = 'legal_risk';

    public function label(): string
    {
        return match ($this) {
            self::Requirement => 'Clear business requirement',
            self::TechnicalFit => 'Technical fit',
            self::Budget => 'Budget availability',
            self::DecisionProcess => 'Decision-making process',
            self::Timeline => 'Expected delivery timeline',
            self::CommercialViability => 'Commercial viability',
            self::Capacity => 'Available engineering capacity',
            self::Certifications => 'Required certifications',
            self::ProcurementEligibility => 'Procurement eligibility',
            self::Security => 'Security requirements',
            self::Partnership => 'Partnership requirements',
            self::LegalRisk => 'Legal or contractual risks',
        };
    }
}

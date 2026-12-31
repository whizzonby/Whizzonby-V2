<?php

namespace App\Modules\BusinessDevelopment\Enums;

/** The role a contact plays. A role never implies purchasing authority. */
enum ContactRole: string
{
    use HasOptions;

    case DecisionMaker = 'decision_maker';
    case TechnicalEvaluator = 'technical_evaluator';
    case ProcurementOfficer = 'procurement_officer';
    case ProjectSponsor = 'project_sponsor';
    case FinanceContact = 'finance_contact';
    case PartnershipContact = 'partnership_contact';
    case General = 'general';

    public function label(): string
    {
        return match ($this) {
            self::DecisionMaker => 'Decision maker',
            self::TechnicalEvaluator => 'Technical evaluator',
            self::ProcurementOfficer => 'Procurement officer',
            self::ProjectSponsor => 'Project sponsor',
            self::FinanceContact => 'Finance contact',
            self::PartnershipContact => 'Partnership contact',
            self::General => 'General contact',
        };
    }
}

<?php

namespace App\Modules\Procurement\Enums;

/** Kinds of tracked deadline (spec §32). */
enum DeadlineKind: string
{
    use HasOptions;

    case Clarification = 'clarification';
    case Submission = 'submission';
    case InternalReview = 'internal_review';
    case DocumentPreparation = 'document_preparation';
    case PartnerResponse = 'partner_response';
    case CredentialRenewal = 'credential_renewal';
    case InsuranceRenewal = 'insurance_renewal';
    case RegistrationRenewal = 'registration_renewal';
    case PolicyReview = 'policy_review';
    case DocumentExpiry = 'document_expiry';
    // Sprint 5: the same engine reminds CRM and commercial dates (ADR-041).
    case TaskDue = 'task_due';
    case ContractStart = 'contract_start';
    case ContractRenewal = 'contract_renewal';
    case ContractExpiry = 'contract_expiry';
    case ContractNotice = 'contract_notice';
    case ContractReview = 'contract_review';
    case ContractMilestone = 'contract_milestone';
    case ProposalExpiry = 'proposal_expiry';
    case PartnershipReview = 'partnership_review';

    public function label(): string
    {
        return match ($this) {
            self::Clarification => 'Clarification deadline',
            self::Submission => 'Submission deadline',
            self::InternalReview => 'Internal review',
            self::DocumentPreparation => 'Document preparation',
            self::PartnerResponse => 'Partner response',
            self::CredentialRenewal => 'Credential renewal',
            self::InsuranceRenewal => 'Insurance renewal',
            self::RegistrationRenewal => 'Registration renewal',
            self::PolicyReview => 'Policy review',
            self::DocumentExpiry => 'Document expiry',
            self::TaskDue => 'Follow-up task',
            self::ContractStart => 'Contract start',
            self::ContractRenewal => 'Contract renewal',
            self::ContractExpiry => 'Contract expiry',
            self::ContractNotice => 'Contract notice deadline',
            self::ContractReview => 'Commercial review',
            self::ContractMilestone => 'Contract milestone',
            self::ProposalExpiry => 'Proposal validity ends',
            self::PartnershipReview => 'Partnership review',
        };
    }
}

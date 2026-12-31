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
        };
    }
}

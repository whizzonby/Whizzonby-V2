<?php

namespace App\Modules\Commercial\Enums;

/** Commercial document types (spec §30). */
enum CommercialDocumentType: string
{
    use HasOptions;

    case Proposal = 'proposal';
    case Quotation = 'quotation';
    case SignedContract = 'signed_contract';
    case StatementOfWork = 'statement_of_work';
    case Nda = 'nda';
    case MeetingDocument = 'meeting_document';
    case Correspondence = 'correspondence';
    case PartnershipAgreement = 'partnership_agreement';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Proposal => 'Proposal',
            self::Quotation => 'Quotation',
            self::SignedContract => 'Signed contract',
            self::StatementOfWork => 'Statement of work',
            self::Nda => 'Non-disclosure agreement',
            self::MeetingDocument => 'Meeting document',
            self::Correspondence => 'Commercial correspondence',
            self::PartnershipAgreement => 'Partnership agreement',
            self::Other => 'Other',
        };
    }
}

<?php

namespace App\Modules\BusinessDevelopment\Enums;

/** Interaction types for the activity timeline (spec §17). */
enum ActivityType: string
{
    use HasOptions;

    case Call = 'call';
    case Email = 'email';
    case Meeting = 'meeting';
    case Discovery = 'discovery';
    case TechnicalConsultation = 'technical_consultation';
    case ProcurementClarification = 'procurement_clarification';
    case ProposalDiscussion = 'proposal_discussion';
    case FollowUp = 'follow_up';
    case InternalNote = 'internal_note';
    case PartnershipDiscussion = 'partnership_discussion';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Call => 'Phone call',
            self::Email => 'Email',
            self::Meeting => 'Meeting',
            self::Discovery => 'Discovery session',
            self::TechnicalConsultation => 'Technical consultation',
            self::ProcurementClarification => 'Procurement clarification',
            self::ProposalDiscussion => 'Proposal discussion',
            self::FollowUp => 'Follow-up',
            self::InternalNote => 'Internal note',
            self::PartnershipDiscussion => 'Partnership discussion',
            self::Other => 'Other',
        };
    }
}

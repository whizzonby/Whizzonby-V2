<?php

namespace App\Modules\Commercial\Enums;

/** Proposal lifecycle (spec §23). */
enum ProposalStatus: string
{
    use HasOptions;

    case Draft = 'draft';
    case InReview = 'in_review';
    case Returned = 'returned';
    case Approved = 'approved';
    case Submitted = 'submitted';
    case UnderNegotiation = 'under_negotiation';
    case Accepted = 'accepted';
    case Rejected = 'rejected';
    case Expired = 'expired';
    case Withdrawn = 'withdrawn';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Draft',
            self::InReview => 'In review',
            self::Returned => 'Returned for revision',
            self::Approved => 'Approved',
            self::Submitted => 'Submitted',
            self::UnderNegotiation => 'Under negotiation',
            self::Accepted => 'Accepted',
            self::Rejected => 'Rejected',
            self::Expired => 'Expired',
            self::Withdrawn => 'Withdrawn',
        };
    }

    /** Filament badge colour. The label always carries the meaning; colour is secondary. */
    public function color(): string
    {
        return match ($this) {
            self::Draft => 'gray',
            self::InReview => 'warning',
            self::Returned => 'danger',
            self::Approved => 'success',
            self::Submitted => 'info',
            self::UnderNegotiation => 'warning',
            self::Accepted => 'success',
            self::Rejected => 'gray',
            self::Expired => 'gray',
            self::Withdrawn => 'gray',
        };
    }
}

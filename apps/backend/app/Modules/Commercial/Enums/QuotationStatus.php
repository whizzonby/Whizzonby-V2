<?php

namespace App\Modules\Commercial\Enums;

/** Quotation lifecycle. */
enum QuotationStatus: string
{
    use HasOptions;

    case Draft = 'draft';
    case InReview = 'in_review';
    case Returned = 'returned';
    case Approved = 'approved';
    case Issued = 'issued';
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
            self::Issued => 'Issued',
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
            self::Issued => 'info',
            self::Accepted => 'success',
            self::Rejected => 'gray',
            self::Expired => 'gray',
            self::Withdrawn => 'gray',
        };
    }
}

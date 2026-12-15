<?php

namespace App\Modules\Enquiries;

enum EnquiryStatus: string
{
    case New = 'new';
    case UnderReview = 'under_review';
    case Responded = 'responded';
    case Closed = 'closed';
    case Spam = 'spam';

    public function label(): string
    {
        return match ($this) {
            self::New => 'New',
            self::UnderReview => 'Under review',
            self::Responded => 'Responded',
            self::Closed => 'Closed',
            self::Spam => 'Spam',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::New => 'info',
            self::UnderReview => 'warning',
            self::Responded => 'success',
            self::Closed, self::Spam => 'gray',
        };
    }

    /** @return array<string,string> */
    public static function options(): array
    {
        return array_combine(array_map(fn (self $s) => $s->value, self::cases()), array_map(fn (self $s) => $s->label(), self::cases()));
    }
}

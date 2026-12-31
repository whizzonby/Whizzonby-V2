<?php

namespace App\Modules\Marketing\Enums;

/** Acquisition channel (spec §34). "unknown" is a real value: never guessed. */
enum Channel: string
{
    use Labels;

    case Organic = 'organic_search';
    case Email = 'email';
    case Social = 'social';
    case Paid = 'paid';
    case Partnership = 'partnership';
    case Event = 'event';
    case Procurement = 'procurement';
    case Referral = 'referral';
    case Direct = 'direct';
    case Other = 'other';
    case Unknown = 'unknown';

    public function label(): string
    {
        return match ($this) {
            self::Organic => 'Organic search', self::Email => 'Email', self::Social => 'Social', self::Paid => 'Paid',
            self::Partnership => 'Partnership', self::Event => 'Event', self::Procurement => 'Procurement portal',
            self::Referral => 'Referral (another site)', self::Direct => 'Direct', self::Other => 'Other', self::Unknown => 'Unknown',
        };
    }

    /** Channel from a recorded utm_medium only; anything unrecognised is Other, nothing is inferred. */
    public static function fromMedium(?string $medium): ?self
    {
        return match (strtolower(trim((string) $medium))) {
            '' => null,
            'organic', 'seo' => self::Organic,
            'email', 'newsletter' => self::Email,
            'social', 'social-organic', 'linkedin' => self::Social,
            'cpc', 'ppc', 'paid', 'paid-social', 'display' => self::Paid,
            'partner', 'partnership' => self::Partnership,
            'event' => self::Event,
            'procurement', 'tender' => self::Procurement,
            'referral' => self::Referral,
            default => self::Other,
        };
    }
}

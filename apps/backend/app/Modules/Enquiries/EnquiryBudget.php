<?php

namespace App\Modules\Enquiries;

/**
 * Budget classification for routing and triage only. These are NOT minimum contract values or
 * advertised prices (Sprint 2 §19).
 */
enum EnquiryBudget: string
{
    case NotDetermined = 'not_determined';
    case Under5k = 'under_5k';
    case From5kTo15k = '5k_15k';
    case From15kTo50k = '15k_50k';
    case From50kTo100k = '50k_100k';
    case Over100k = '100k_plus';
    case PreferToDiscuss = 'prefer_to_discuss';

    public function label(): string
    {
        return match ($this) {
            self::NotDetermined => 'Not yet determined',
            self::Under5k => 'Under £5,000',
            self::From5kTo15k => '£5,000–£15,000',
            self::From15kTo50k => '£15,000–£50,000',
            self::From50kTo100k => '£50,000–£100,000',
            self::Over100k => '£100,000 or more',
            self::PreferToDiscuss => 'Prefer to discuss',
        };
    }

    /** @return array<string,string> */
    public static function options(): array
    {
        return array_combine(array_map(fn (self $b) => $b->value, self::cases()), array_map(fn (self $b) => $b->label(), self::cases()));
    }
}

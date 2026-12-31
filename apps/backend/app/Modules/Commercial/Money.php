<?php

namespace App\Modules\Commercial;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use InvalidArgumentException;

/**
 * Currency rules for commercial calculations (spec §27, ADR-044).
 *
 * - Supported currencies and their precision (ISO 4217 minor units). Amounts are decimal strings
 *   handled with brick/math: floats are never used for money.
 * - Rounding: half-up to the currency's precision, at line level (see QuotationCalculator).
 * - Different currencies are never added together: totals are always reported per currency.
 */
final class Money
{
    /** @var array<string,int> currency => decimal places */
    public const CURRENCIES = [
        'GBP' => 2, 'EUR' => 2, 'USD' => 2, 'CAD' => 2, 'AUD' => 2, 'CHF' => 2,
        'GHS' => 2, 'NGN' => 2, 'KES' => 2, 'ZAR' => 2, 'XOF' => 0, 'XAF' => 0,
    ];

    public static function precision(string $currency): int
    {
        $currency = strtoupper($currency);
        if (! array_key_exists($currency, self::CURRENCIES)) {
            throw new InvalidArgumentException("Unsupported currency: {$currency}");
        }

        return self::CURRENCIES[$currency];
    }

    public static function round(BigDecimal|string|int $amount, string $currency): BigDecimal
    {
        return BigDecimal::of((string) $amount)->toScale(self::precision($currency), RoundingMode::HalfUp);
    }

    /** Fixed two-decimal string for storage in numeric(15,2) columns (zero-decimal currencies store .00). */
    public static function store(BigDecimal $amount): string
    {
        return (string) $amount->toScale(2, RoundingMode::HalfUp);
    }

    /** "GBP 12,345.60" — formatting for display only. */
    public static function format(BigDecimal|string|null $amount, ?string $currency): string
    {
        if ($amount === null || $amount === '' || $currency === null) {
            return '—';
        }
        $places = self::CURRENCIES[strtoupper($currency)] ?? 2;
        $value = BigDecimal::of((string) $amount)->toScale($places, RoundingMode::HalfUp);
        [$int, $frac] = array_pad(explode('.', (string) $value->abs()), 2, '');
        $int = strrev(implode(',', str_split(strrev($int), 3)));

        return strtoupper($currency).' '.($value->isNegative() ? '-' : '').$int.($places > 0 ? '.'.$frac : '');
    }

    /** @return array<string,string> */
    public static function options(): array
    {
        return array_combine(array_keys(self::CURRENCIES), array_keys(self::CURRENCIES));
    }

    /**
     * Sums amounts per currency. Never converts.
     *
     * @param  iterable<array{0:?string,1:?string}>  $rows  [amount, currency]
     * @return array<string,string> currency => total
     */
    public static function totalsByCurrency(iterable $rows): array
    {
        $totals = [];
        foreach ($rows as [$amount, $currency]) {
            if ($amount === null || $amount === '' || $currency === null) {
                continue;
            }
            $totals[$currency] = ($totals[$currency] ?? BigDecimal::zero())->plus(BigDecimal::of((string) $amount));
        }
        ksort($totals);

        return array_map(fn (BigDecimal $d) => (string) $d->toScale(2, RoundingMode::HalfUp), $totals);
    }
}

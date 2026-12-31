<?php

namespace App\Modules\Commercial;

use Brick\Math\BigDecimal;
use Brick\Math\Exception\MathException;
use Brick\Math\RoundingMode;
use Illuminate\Validation\ValidationException;

/**
 * Quotation arithmetic (spec §27, ADR-044). All values are decimal strings; nothing is a float.
 *
 * Per line, in this order, each step rounded half-up to the currency's precision:
 *   subtotal = quantity × unit price
 *   discount = subtotal × discount% ÷ 100
 *   taxable  = subtotal − discount
 *   tax      = taxable × tax% ÷ 100        (tax% only from an approved rate; 0 when none applies)
 *   total    = taxable + tax
 * Quotation totals are the sums of the rounded line values, so the lines always add up to the
 * totals shown on the PDF.
 *
 * Validation: quantity > 0, unit price ≥ 0, discount 0–100 %, tax 0–100 %. Negative values and
 * credit adjustments are not supported (no adjustment workflow exists).
 */
class QuotationCalculator
{
    /**
     * @param  array{quantity:string|int, unit_price:string|int, discount_percent?:string|int|null, tax_percent?:string|int|null}  $line
     * @return array{subtotal:string, discount:string, tax:string, total:string}
     */
    public function line(array $line, string $currency): array
    {
        try {
            $qty = BigDecimal::of((string) $line['quantity']);
            $price = BigDecimal::of((string) $line['unit_price']);
            $discountPct = BigDecimal::of((string) ($line['discount_percent'] ?? '0') ?: '0');
            $taxPct = BigDecimal::of((string) ($line['tax_percent'] ?? '0') ?: '0');
        } catch (MathException) {
            throw ValidationException::withMessages(['items' => 'Quantities, prices and percentages must be numbers.']);
        }
        if (! $qty->isPositive()) {
            throw ValidationException::withMessages(['items' => 'Quantities must be greater than zero.']);
        }
        if ($price->isNegative()) {
            throw ValidationException::withMessages(['items' => 'Unit prices cannot be negative.']);
        }
        foreach (['discount' => $discountPct, 'tax' => $taxPct] as $name => $pct) {
            if ($pct->isNegative() || $pct->isGreaterThan(100)) {
                throw ValidationException::withMessages(['items' => ucfirst($name).' must be between 0% and 100%.']);
            }
        }

        $subtotal = Money::round($qty->multipliedBy($price), $currency);
        $discount = Money::round($subtotal->multipliedBy($discountPct)->dividedBy(100, 10, RoundingMode::HalfUp), $currency);
        $taxable = $subtotal->minus($discount);
        $tax = Money::round($taxable->multipliedBy($taxPct)->dividedBy(100, 10, RoundingMode::HalfUp), $currency);

        return [
            'subtotal' => Money::store($subtotal),
            'discount' => Money::store($discount),
            'tax' => Money::store($tax),
            'total' => Money::store($taxable->plus($tax)),
        ];
    }

    /**
     * @param  list<array{quantity:string|int, unit_price:string|int, discount_percent?:string|int|null, tax_percent?:string|int|null}>  $lines
     * @return array{lines:list<array{subtotal:string,discount:string,tax:string,total:string}>, subtotal:string, discount_total:string, tax_total:string, total:string}
     */
    public function totals(array $lines, string $currency): array
    {
        Money::precision($currency); // validates the currency
        $out = [];
        $sum = ['subtotal' => BigDecimal::zero(), 'discount' => BigDecimal::zero(), 'tax' => BigDecimal::zero(), 'total' => BigDecimal::zero()];
        foreach ($lines as $line) {
            $l = $this->line($line, $currency);
            $out[] = $l;
            foreach ($sum as $k => $v) {
                $sum[$k] = $v->plus(BigDecimal::of($l[$k]));
            }
        }

        return [
            'lines' => $out,
            'subtotal' => Money::store($sum['subtotal']),
            'discount_total' => Money::store($sum['discount']),
            'tax_total' => Money::store($sum['tax']),
            'total' => Money::store($sum['total']),
        ];
    }
}

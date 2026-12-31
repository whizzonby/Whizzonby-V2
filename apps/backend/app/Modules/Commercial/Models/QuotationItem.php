<?php

namespace App\Modules\Commercial\Models;

use App\Modules\Commercial\Enums\QuotationUnit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One quotation line. Line amounts are written by QuotationWorkflow::recalculate() only.
 *
 * @property int $id
 * @property int $quotation_id
 * @property string $description
 * @property QuotationUnit $unit
 * @property string $quantity
 * @property string $unit_price
 * @property string $discount_percent
 * @property ?int $commercial_tax_rate_id
 * @property string $tax_percent
 * @property string $line_subtotal
 * @property string $line_discount
 * @property string $line_tax
 * @property string $line_total
 * @property int $sort_order
 * @property-read ?TaxRate $taxRate
 */
class QuotationItem extends Model
{
    public $timestamps = false;

    protected $fillable = ['description', 'unit', 'quantity', 'unit_price', 'discount_percent', 'commercial_tax_rate_id', 'sort_order'];

    protected function casts(): array
    {
        return [
            'unit' => QuotationUnit::class,
            'quantity' => 'decimal:2',
            'unit_price' => 'decimal:2',
            'discount_percent' => 'decimal:2',
            'tax_percent' => 'decimal:2',
            'line_subtotal' => 'decimal:2',
            'line_discount' => 'decimal:2',
            'line_tax' => 'decimal:2',
            'line_total' => 'decimal:2',
        ];
    }

    /** @return BelongsTo<Quotation, $this> */
    public function quotation(): BelongsTo
    {
        return $this->belongsTo(Quotation::class);
    }

    /** @return BelongsTo<TaxRate, $this> */
    public function taxRate(): BelongsTo
    {
        return $this->belongsTo(TaxRate::class, 'commercial_tax_rate_id');
    }
}

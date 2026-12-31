<?php

namespace App\Modules\Commercial\Models;

use App\Modules\Audit\Concerns\Auditable;
use App\Modules\Identity\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A tax rate configured and approved by an authorised person (spec §26). No rate exists by
 * default and UK VAT is never assumed. Only approved, active rates can be used on quotations;
 * changing the rate removes its approval.
 *
 * @property int $id
 * @property string $name
 * @property string $rate
 * @property string $jurisdiction
 * @property ?string $description
 * @property bool $is_active
 * @property ?int $approved_by
 * @property ?Carbon $approved_at
 */
class TaxRate extends Model
{
    use Auditable;

    protected $table = 'commercial_tax_rates';

    protected $fillable = ['name', 'rate', 'jurisdiction', 'description', 'is_active'];

    protected function casts(): array
    {
        return ['rate' => 'decimal:2', 'is_active' => 'boolean', 'approved_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::creating(fn (TaxRate $t) => $t->created_by ??= auth()->id());
        static::saving(function (TaxRate $t) {
            if ($t->exists && $t->isDirty(['rate', 'jurisdiction'])) {
                $t->approved_by = null;
                $t->approved_at = null;
            }
        });
    }

    /** @param Builder<TaxRate> $q */
    public function scopeUsable(Builder $q): void
    {
        $q->where('is_active', true)->whereNotNull('approved_at');
    }

    public function isUsable(): bool
    {
        return $this->is_active && $this->approved_at !== null;
    }

    public function label(): string
    {
        return "{$this->name} ({$this->rate}%, {$this->jurisdiction})";
    }

    /** @return BelongsTo<User, $this> */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }
}

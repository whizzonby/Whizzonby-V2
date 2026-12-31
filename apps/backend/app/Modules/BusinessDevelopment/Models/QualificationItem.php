<?php

namespace App\Modules\BusinessDevelopment\Models;

use App\Modules\Audit\Concerns\Auditable;
use App\Modules\BusinessDevelopment\Enums\CheckOutcome;
use App\Modules\BusinessDevelopment\Enums\QualificationCriterion;
use App\Modules\Identity\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One criterion of an opportunity's commercial qualification checklist (spec §16). The checklist
 * informs a human decision; it never qualifies an opportunity by itself.
 *
 * @property int $id
 * @property int $commercial_opportunity_id
 * @property QualificationCriterion $criterion
 * @property CheckOutcome $outcome
 * @property ?string $notes
 * @property ?string $evidence
 * @property ?int $assessed_by
 * @property ?Carbon $assessed_at
 */
class QualificationItem extends Model
{
    use Auditable;

    public $timestamps = false;

    protected $table = 'commercial_qualification_items';

    protected $fillable = ['outcome', 'notes', 'evidence'];

    protected function casts(): array
    {
        return ['criterion' => QualificationCriterion::class, 'outcome' => CheckOutcome::class, 'assessed_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::saving(function (QualificationItem $i) {
            if ($i->isDirty(['outcome', 'notes', 'evidence']) && $i->exists) {
                $i->assessed_by = auth()->id() ?? $i->assessed_by;
                $i->assessed_at = now();
            }
        });
    }

    /** @return BelongsTo<CommercialOpportunity, $this> */
    public function opportunity(): BelongsTo
    {
        return $this->belongsTo(CommercialOpportunity::class, 'commercial_opportunity_id');
    }

    /** @return BelongsTo<User, $this> */
    public function assessor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assessed_by');
    }
}

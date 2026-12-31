<?php

namespace App\Modules\Procurement\Models;

use App\Modules\Audit\Concerns\Auditable;
use App\Modules\Identity\Models\User;
use App\Modules\Procurement\Enums\CheckOutcome;
use App\Modules\Procurement\Enums\QualificationArea;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One line of an opportunity's bid qualification checklist (spec §30). There is deliberately
 * no score: the checklist informs a human go/no-go decision and never declares eligibility.
 *
 * @property int $id
 * @property int $procurement_opportunity_id
 * @property QualificationArea $area
 * @property ?string $question
 * @property bool $is_mandatory
 * @property CheckOutcome $outcome
 * @property ?string $evidence
 * @property ?string $notes
 * @property ?int $assessed_by
 * @property ?Carbon $assessed_at
 * @property int $sort_order
 */
class QualificationCheck extends Model
{
    use Auditable;

    protected $table = 'procurement_qualification_checks';

    /** Mirrors the column defaults, so a new model's in-memory state matches the database. */
    protected $attributes = [
        'outcome' => 'unknown',
        'is_mandatory' => false,
        'sort_order' => 0,
    ];

    protected $fillable = ['area', 'question', 'is_mandatory', 'outcome', 'evidence', 'notes', 'sort_order'];

    protected function casts(): array
    {
        return [
            'area' => QualificationArea::class,
            'outcome' => CheckOutcome::class,
            'is_mandatory' => 'boolean',
            'assessed_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (QualificationCheck $c) {
            if ($c->isDirty('outcome')) {
                $c->assessed_at = $c->outcome === CheckOutcome::Unknown ? null : now();
                $c->assessed_by = $c->outcome === CheckOutcome::Unknown ? null : auth()->id();
            }
        });
    }

    /** @return BelongsTo<User, $this> */
    public function assessor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assessed_by');
    }
}

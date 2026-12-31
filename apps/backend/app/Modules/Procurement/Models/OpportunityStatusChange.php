<?php

namespace App\Modules\Procurement\Models;

use App\Modules\Identity\Models\User;
use App\Modules\Procurement\Enums\OpportunityStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * Append-only status history of an opportunity (spec §29): who moved it, when, why, and the
 * supporting evidence for submissions and awards.
 *
 * @property int $id
 * @property int $procurement_opportunity_id
 * @property ?OpportunityStatus $from_status
 * @property OpportunityStatus $to_status
 * @property ?int $user_id
 * @property ?string $note
 * @property ?string $evidence
 * @property Carbon $created_at
 */
class OpportunityStatusChange extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'procurement_opportunity_status_history';

    protected $fillable = ['from_status', 'to_status', 'user_id', 'note', 'evidence'];

    protected function casts(): array
    {
        return ['from_status' => OpportunityStatus::class, 'to_status' => OpportunityStatus::class, 'created_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Status history is append-only.'));
        static::deleting(function () {
            throw new LogicException('Status history is append-only.');
        });
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}

<?php

namespace App\Modules\BusinessDevelopment\Models;

use App\Modules\BusinessDevelopment\Enums\PipelineStage;
use App\Modules\Identity\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * Append-only record of every pipeline stage transition (spec §14).
 *
 * @property ?PipelineStage $from_stage
 * @property PipelineStage $to_stage
 * @property ?int $user_id
 * @property ?string $reason
 */
class OpportunityStageChange extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'commercial_opportunity_stage_history';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['from_stage' => PipelineStage::class, 'to_stage' => PipelineStage::class, 'created_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Stage history is append-only.'));
        static::deleting(fn () => throw new LogicException('Stage history is append-only.'));
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}

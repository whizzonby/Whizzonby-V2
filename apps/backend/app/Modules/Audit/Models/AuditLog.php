<?php

namespace App\Modules\Audit\Models;

use App\Modules\Identity\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * Append-only audit record. The application can create rows but never update or
 * delete them. Retention pruning (model:prune) uses a mass delete query, which skips
 * these model guards on purpose.
 *
 * @property int $id
 * @property ?int $user_id
 * @property string $event
 * @property ?string $description
 * @property ?array<string,mixed> $old_values
 * @property ?array<string,mixed> $new_values
 * @property ?string $ip_address
 * @property ?string $user_agent
 * @property ?string $request_id
 * @property Carbon $created_at
 */
class AuditLog extends Model
{
    use MassPrunable;

    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'old_values' => 'array',
            'new_values' => 'array',
            'created_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Audit logs are immutable.'));
        static::deleting(fn () => throw new LogicException('Audit logs are immutable.'));
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return MorphTo<Model, $this> */
    public function auditable(): MorphTo
    {
        return $this->morphTo();
    }

    /** @return Builder<static> */
    public function prunable(): Builder
    {
        $days = (int) config('whizzonby.audit.retention_days', 730);

        return static::query()->where('created_at', '<', now()->subDays($days));
    }
}

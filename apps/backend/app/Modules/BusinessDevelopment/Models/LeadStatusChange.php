<?php

namespace App\Modules\BusinessDevelopment\Models;

use App\Modules\BusinessDevelopment\Enums\LeadStatus;
use App\Modules\Identity\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * Append-only lead status history.
 *
 * @property ?LeadStatus $from_status
 * @property LeadStatus $to_status
 * @property ?int $user_id
 * @property ?string $note
 */
class LeadStatusChange extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'lead_status_history';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['from_status' => LeadStatus::class, 'to_status' => LeadStatus::class, 'created_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Status history is append-only.'));
        static::deleting(fn () => throw new LogicException('Status history is append-only.'));
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}

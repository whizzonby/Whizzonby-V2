<?php

namespace App\Modules\Portfolio\Models;

use App\Modules\Identity\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use LogicException;

/**
 * Publication history for a portfolio record: who submitted, returned, approved, published,
 * archived it, and when approval was reset by a material change. Append-only. Never public.
 *
 * @property int $id
 * @property string $action
 * @property ?string $from_status
 * @property ?string $to_status
 * @property ?int $user_id
 * @property ?string $note
 * @property ?string $fingerprint
 */
class ContentApproval extends Model
{
    public const UPDATED_AT = null;

    public const SUBMITTED = 'submitted';

    public const RETURNED = 'returned';

    public const APPROVED = 'approved';

    public const PUBLISHED = 'published';

    public const UNPUBLISHED = 'unpublished';

    public const ARCHIVED = 'archived';

    public const RESTORED = 'restored';

    public const APPROVAL_RESET = 'approval_reset';

    protected $fillable = ['action', 'from_status', 'to_status', 'user_id', 'note', 'fingerprint'];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::creating(fn (ContentApproval $a) => $a->note = $a->note !== null ? trim(strip_tags($a->note)) : null);
        static::updating(fn () => throw new LogicException('Approval history cannot be edited.'));
        static::deleting(fn () => throw new LogicException('Approval history cannot be deleted.'));
    }

    public static function label(string $action): string
    {
        return match ($action) {
            self::SUBMITTED => 'Submitted for review',
            self::RETURNED => 'Returned for revision',
            self::APPROVED => 'Claims approved',
            self::PUBLISHED => 'Published',
            self::UNPUBLISHED => 'Unpublished',
            self::ARCHIVED => 'Archived',
            self::RESTORED => 'Restored to draft',
            self::APPROVAL_RESET => 'Approval reset (material change)',
            default => $action,
        };
    }

    /** @return MorphTo<Model, $this> */
    public function approvable(): MorphTo
    {
        return $this->morphTo();
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}

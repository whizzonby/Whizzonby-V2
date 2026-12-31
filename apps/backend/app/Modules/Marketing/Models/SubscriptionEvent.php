<?php

namespace App\Modules\Marketing\Models;

use App\Modules\Identity\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * Consent evidence: every subscription change with when, how and by whom. Append-only.
 *
 * @property int $id
 * @property int $newsletter_subscriber_id
 * @property string $action
 * @property ?string $detail
 * @property string $actor
 * @property ?int $user_id
 * @property ?Carbon $created_at
 * @property-read ?User $user
 */
class SubscriptionEvent extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Subscription history is append-only.'));
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}

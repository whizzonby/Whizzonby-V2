<?php

namespace App\Modules\Insights\Models;

use App\Modules\Identity\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * Append-only editorial history: submissions, returns, approvals, scheduling, publication,
 * withdrawal and revisions, with who and why.
 *
 * @property int $id
 * @property int $article_id
 * @property ?int $article_version_id
 * @property string $action
 * @property ?string $from_status
 * @property ?string $to_status
 * @property ?string $note
 * @property ?int $user_id
 * @property ?Carbon $created_at
 * @property-read ?User $user
 */
class ArticleEvent extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Editorial history is append-only.'));
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}

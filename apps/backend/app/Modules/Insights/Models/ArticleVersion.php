<?php

namespace App\Modules\Insights\Models;

use App\Modules\Identity\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * An approved, immutable snapshot of an article: exactly what readers see once it is live.
 *
 * @property int $id
 * @property int $article_id
 * @property int $version_number
 * @property array<string,mixed> $snapshot
 * @property string $content_hash
 * @property ?string $change_summary
 * @property ?int $created_by
 * @property ?int $approved_by
 * @property ?Carbon $approved_at
 * @property ?Carbon $created_at
 * @property-read Article $article
 * @property-read ?User $approver
 */
class ArticleVersion extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['snapshot' => 'array', 'approved_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Article versions are immutable.'));
        static::deleting(fn () => throw new LogicException('Article versions are kept as the publication record.'));
    }

    /** @return BelongsTo<Article, $this> */
    public function article(): BelongsTo
    {
        return $this->belongsTo(Article::class);
    }

    /** @return BelongsTo<User, $this> */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }
}

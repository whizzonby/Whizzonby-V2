<?php

namespace App\Modules\Content\Models;

use App\Modules\Audit\Concerns\Auditable;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Permission;
use Database\Factories\PageFactory;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * A basic CMS page record. Sprint 1 stores pages but doesn't render them on the
 * public site yet. Navigation items can link to a page, and the public navigation API
 * only shows those links once the page is published.
 *
 * @property int $id
 * @property string $title
 * @property string $slug
 * @property ?string $summary
 * @property ?string $body
 * @property string $status
 * @property ?Carbon $published_at
 */
class Page extends Model
{
    /** @use HasFactory<PageFactory> */
    use Auditable, HasFactory, SoftDeletes;

    public const STATUS_DRAFT = 'draft';

    public const STATUS_PUBLISHED = 'published';

    /** Slugs the frontend owns. Pages can't take them, so routes don't collide. */
    public const RESERVED_SLUGS = ['api', 'admin', 'dev', 'sitemap.xml', 'robots.txt', 'livewire', 'up', '_next'];

    protected $fillable = ['title', 'slug', 'summary', 'body', 'status', 'published_at'];

    protected static function newFactory(): PageFactory
    {
        return PageFactory::new();
    }

    protected function casts(): array
    {
        return ['published_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::creating(function (Page $p) {
            $p->created_by ??= auth()->id();
        });
        static::saving(function (Page $p) {
            // Defence in depth: whatever the UI does, a signed-in user without pages.publish
            // can't publish or unpublish. Console and seeders run without a user, so the guard doesn't apply there.
            $user = auth()->user();
            $publishingChange = $p->isDirty('status') && ($p->status === self::STATUS_PUBLISHED || $p->getOriginal('status') === self::STATUS_PUBLISHED);
            if ($user !== null && $publishingChange && ! $user->can(Permission::PagesPublish->value)) {
                throw new AuthorizationException('You are not permitted to publish or unpublish pages.');
            }

            $p->updated_by = auth()->id() ?? $p->updated_by;
            if ($p->status === self::STATUS_PUBLISHED && $p->published_at === null) {
                $p->published_at = now();
            }
        });
    }

    /** @param Builder<Page> $q */
    public function scopePublished(Builder $q): void
    {
        $q->where('status', self::STATUS_PUBLISHED)->where('published_at', '<=', now());
    }

    public function isPublished(): bool
    {
        return $this->status === self::STATUS_PUBLISHED && $this->published_at !== null && $this->published_at->lte(now());
    }

    public function publicPath(): string
    {
        return '/'.ltrim($this->slug, '/');
    }

    /** @return MorphOne<SeoMetadata, $this> */
    public function seo(): MorphOne
    {
        return $this->morphOne(SeoMetadata::class, 'seoable');
    }

    /** @return BelongsTo<User, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return BelongsTo<User, $this> */
    public function editor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}

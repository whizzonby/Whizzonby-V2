<?php

namespace App\Modules\Content\Models;

use App\Modules\Audit\Concerns\Auditable;
use App\Modules\Content\ContentSections;
use App\Modules\Content\HtmlSanitizer;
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
use Illuminate\Validation\ValidationException;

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
 * @property string $type
 * @property ?string $introduction
 * @property ?array<int, array<string, mixed>> $sections
 * @property ?int $featured_image_id
 * @property ?string $legal_review_status
 * @property ?Carbon $published_at
 */
class Page extends Model
{
    /** @use HasFactory<PageFactory> */
    use Auditable, HasFactory, SoftDeletes;

    public const STATUS_DRAFT = 'draft';

    public const STATUS_PUBLISHED = 'published';

    public const TYPE_STANDARD = 'standard';

    public const TYPE_LEGAL = 'legal';

    public const LEGAL_DRAFT = 'draft';

    public const LEGAL_IN_REVIEW = 'in_review';

    public const LEGAL_APPROVED = 'approved';

    /**
     * Slugs the frontend owns as coded routes. CMS pages can't take them, so routes don't collide.
     * Legal slugs (privacy, cookies, terms, accessibility) are deliberately NOT reserved: they are CMS pages.
     */
    public const RESERVED_SLUGS = [
        'api', 'admin', 'dev', 'sitemap.xml', 'robots.txt', 'livewire', 'up', '_next', '.well-known',
        'about', 'services', 'our-approach', 'partnerships', 'contact', 'industries', 'our-work',
        'case-studies', 'products', 'procurement', 'insights', 'storage',
    ];

    protected $fillable = [
        'title', 'slug', 'type', 'summary', 'introduction', 'body', 'sections', 'featured_image_id',
        'status', 'published_at', 'legal_review_status', 'legal_reviewed_by', 'legal_reviewed_on',
    ];

    protected static function newFactory(): PageFactory
    {
        return PageFactory::new();
    }

    protected function casts(): array
    {
        return [
            'published_at' => 'datetime',
            'sections' => 'array',
            'legal_reviewed_on' => 'date',
        ];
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

            // Legal notices can't be published until a named reviewer has approved them (§26).
            if ($p->type === self::TYPE_LEGAL && $p->status === self::STATUS_PUBLISHED
                && $p->legal_review_status !== self::LEGAL_APPROVED) {
                throw ValidationException::withMessages([
                    'status' => 'Legal pages can only be published after their legal review is marked as approved.',
                ]);
            }
            if ($p->type === self::TYPE_LEGAL) {
                $p->legal_review_status ??= self::LEGAL_DRAFT;
            }

            // Every write path is validated and sanitised, not just the admin form.
            if ($p->isDirty('body')) {
                $p->body = app(HtmlSanitizer::class)->clean($p->body);
            }
            if ($p->isDirty('sections')) {
                $p->sections = app(ContentSections::class)->normalise($p->sections);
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

    public function isLegal(): bool
    {
        return $this->type === self::TYPE_LEGAL;
    }

    /** @return BelongsTo<MediaAsset, $this> */
    public function featuredImage(): BelongsTo
    {
        return $this->belongsTo(MediaAsset::class, 'featured_image_id');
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

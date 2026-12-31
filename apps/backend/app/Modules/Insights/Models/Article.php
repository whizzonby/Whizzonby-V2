<?php

namespace App\Modules\Insights\Models;

use App\Modules\Audit\Concerns\Auditable;
use App\Modules\Content\Models\MediaAsset;
use App\Modules\Content\Models\SeoMetadata;
use App\Modules\Content\Models\Service;
use App\Modules\Identity\Models\User;
use App\Modules\Insights\ArticleBody;
use App\Modules\Insights\ArticleReferences;
use App\Modules\Insights\ArticleWorkflow;
use App\Modules\Insights\Enums\ArticleStatus;
use App\Modules\Insights\Enums\ArticleType;
use App\Modules\Portfolio\Models\CaseStudy;
use App\Modules\Portfolio\Models\Industry;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphOne;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * An Insights article (spec §10). The row is the editors' working copy; the public sees only the
 * live version (an approved, immutable snapshot) — see ADR-047.
 *
 * @property int $id
 * @property string $uuid
 * @property string $slug
 * @property string $title
 * @property ?string $subtitle
 * @property ?string $summary
 * @property ArticleType $article_type
 * @property ?int $primary_topic_id
 * @property ?int $author_id
 * @property ?int $reviewer_id
 * @property ?int $featured_media_id
 * @property ?string $image_caption
 * @property list<array<string,mixed>>|null $body
 * @property list<array<string,mixed>>|null $references
 * @property list<string>|null $tags
 * @property ?string $editorial_notes
 * @property bool $is_featured
 * @property ArticleStatus $status
 * @property ?Carbon $scheduled_for
 * @property ?Carbon $published_at
 * @property ?Carbon $last_reviewed_on
 * @property ?Carbon $content_updated_at
 * @property ?int $live_version_id
 * @property ?string $live_slug
 * @property ?int $approved_version_id
 * @property ?int $submitted_by
 * @property ?int $approved_by
 * @property ?Carbon $approved_at
 * @property ?Carbon $withdrawn_at
 * @property ?string $withdrawal_reason
 * @property bool $is_fixture
 * @property ?int $created_by
 * @property ?int $updated_by
 * @property-read ?Topic $primaryTopic
 * @property-read ?Author $author
 * @property-read ?ArticleVersion $liveVersion
 * @property-read ?ArticleVersion $approvedVersion
 * @property-read ?MediaAsset $featuredImage
 */
class Article extends Model
{
    use Auditable;

    /** Fields whose change is "material" and needs fresh review (spec §12). */
    public const CONTENT = ['title', 'slug', 'subtitle', 'summary', 'article_type', 'primary_topic_id', 'author_id',
        'featured_media_id', 'image_caption', 'body', 'references', 'tags'];

    protected $fillable = [...self::CONTENT, 'reviewer_id', 'editorial_notes', 'is_featured', 'last_reviewed_on'];

    protected $attributes = ['status' => 'draft', 'is_featured' => false, 'is_fixture' => false];

    protected function casts(): array
    {
        return [
            'article_type' => ArticleType::class,
            'status' => ArticleStatus::class,
            'body' => 'array',
            'references' => 'array',
            'tags' => 'array',
            'is_featured' => 'boolean',
            'is_fixture' => 'boolean',
            'scheduled_for' => 'datetime',
            'published_at' => 'datetime',
            'last_reviewed_on' => 'date',
            'content_updated_at' => 'datetime',
            'approved_at' => 'datetime',
            'withdrawn_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Article $a) {
            $a->uuid ??= (string) Str::uuid();
            $a->created_by ??= auth()->id();
        });
        static::saving(function (Article $a) {
            $a->slug = Str::slug($a->slug ?: $a->title);
            $a->body = ArticleBody::normalise($a->body);
            $a->references = ArticleReferences::normalise($a->references);
            $a->tags = array_values(array_unique(array_filter(array_map(fn ($t) => Str::limit(trim((string) $t), 40, ''), $a->tags ?? []))));
            if ($a->isDirty(self::CONTENT)) {
                $a->updated_by = auth()->id() ?? $a->updated_by;
                $a->content_updated_at = now();
                // A material change to approved or scheduled content needs fresh review; on a
                // published article it starts a revision while the live version stays public.
                if ($a->exists && ! ArticleWorkflow::isTransitioning()) {
                    app(ArticleWorkflow::class)->contentChanged($a);
                }
            }
        });
    }

    /** The public URL: the live slug once published, otherwise the working slug (for previews). */
    public function publicPath(): string
    {
        return '/insights/'.($this->live_slug ?? $this->slug);
    }

    public function isLive(): bool
    {
        return $this->live_version_id !== null && $this->withdrawn_at === null
            && $this->published_at !== null && $this->published_at->lte(now());
    }

    /** Articles with a live version that is due (published_at in the past). @param Builder<Article> $q */
    public function scopeLive(Builder $q): void
    {
        $q->whereNotNull('live_version_id')->whereNull('withdrawn_at')->whereNotNull('published_at')->where('published_at', '<=', now())
            // Development fixtures are never public in production, whatever their status.
            ->when(app()->isProduction(), fn (Builder $q) => $q->where('is_fixture', false));
    }

    /** @return BelongsTo<Topic, $this> */
    public function primaryTopic(): BelongsTo
    {
        return $this->belongsTo(Topic::class, 'primary_topic_id');
    }

    /** @return BelongsToMany<Topic, $this> */
    public function topics(): BelongsToMany
    {
        return $this->belongsToMany(Topic::class, 'article_topic');
    }

    /** @return BelongsTo<Author, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(Author::class);
    }

    /** @return BelongsTo<User, $this> */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewer_id');
    }

    /** @return BelongsTo<MediaAsset, $this> */
    public function featuredImage(): BelongsTo
    {
        return $this->belongsTo(MediaAsset::class, 'featured_media_id');
    }

    /** @return BelongsTo<ArticleVersion, $this> */
    public function liveVersion(): BelongsTo
    {
        return $this->belongsTo(ArticleVersion::class, 'live_version_id');
    }

    /** @return BelongsTo<ArticleVersion, $this> */
    public function approvedVersion(): BelongsTo
    {
        return $this->belongsTo(ArticleVersion::class, 'approved_version_id');
    }

    /** @return HasMany<ArticleVersion, $this> */
    public function versions(): HasMany
    {
        return $this->hasMany(ArticleVersion::class)->orderByDesc('version_number');
    }

    /** @return HasMany<ArticleEvent, $this> */
    public function events(): HasMany
    {
        return $this->hasMany(ArticleEvent::class)->orderByDesc('created_at')->orderByDesc('id');
    }

    /** @return MorphToMany<Service, $this> */
    public function relatedServices(): MorphToMany
    {
        return $this->morphedByMany(Service::class, 'related', 'article_relations')->withPivot('sort_order');
    }

    /** @return MorphToMany<Industry, $this> */
    public function relatedIndustries(): MorphToMany
    {
        return $this->morphedByMany(Industry::class, 'related', 'article_relations')->withPivot('sort_order');
    }

    /** @return MorphToMany<CaseStudy, $this> */
    public function relatedCaseStudies(): MorphToMany
    {
        return $this->morphedByMany(CaseStudy::class, 'related', 'article_relations')->withPivot('sort_order');
    }

    /** @return MorphToMany<Article, $this> */
    public function relatedArticles(): MorphToMany
    {
        return $this->morphedByMany(Article::class, 'related', 'article_relations')->withPivot('sort_order');
    }

    /** @return MorphOne<SeoMetadata, $this> */
    public function seo(): MorphOne
    {
        return $this->morphOne(SeoMetadata::class, 'seoable');
    }
}

<?php

namespace App\Modules\Content\Models;

use App\Modules\Audit\Concerns\Auditable;
use App\Modules\Content\HtmlSanitizer;
use App\Modules\Identity\Permission;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphOne;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * A service area (Sprint 2 §24). The copy is proposed marketing content, editable in
 * Website Management → Services. It is not a verified company fact and must never state
 * clients, certifications or outcomes.
 *
 * @property int $id
 * @property string $title
 * @property string $slug
 * @property ?string $eyebrow
 * @property ?string $headline
 * @property string $summary
 * @property ?string $description
 * @property ?int $featured_image_id
 * @property ?list<string> $challenges
 * @property ?list<array{title:string,text?:string}> $capabilities
 * @property ?list<string> $deliverables
 * @property ?list<string> $technologies
 * @property ?list<array{title:string,text?:string}> $engagement_models
 * @property ?list<array{question:string,answer:string}> $faqs
 * @property int $display_order
 * @property string $status
 * @property ?Carbon $published_at
 */
class Service extends Model
{
    use Auditable;

    public const STATUS_DRAFT = 'draft';

    public const STATUS_PUBLISHED = 'published';

    /** The seven approved service areas. Slugs are fixed: the frontend and nav link to them. */
    public const APPROVED_SLUGS = [
        'software-engineering', 'mobile-app-development', 'cloud-devops', 'cybersecurity',
        'ai-data', 'digital-transformation', 'managed-services',
    ];

    protected $fillable = [
        'title', 'slug', 'eyebrow', 'headline', 'summary', 'description', 'featured_image_id',
        'challenges', 'capabilities', 'deliverables', 'technologies', 'engagement_models', 'faqs',
        'display_order', 'status', 'published_at',
    ];

    protected function casts(): array
    {
        return [
            'challenges' => 'array',
            'capabilities' => 'array',
            'deliverables' => 'array',
            'technologies' => 'array',
            'engagement_models' => 'array',
            'faqs' => 'array',
            'display_order' => 'integer',
            'published_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (Service $s) {
            $user = auth()->user();
            if ($user !== null && $s->isDirty('status') && ! $user->can(Permission::ServicesManage->value)) {
                throw new AuthorizationException('You are not permitted to publish or unpublish services.');
            }

            if ($s->isDirty('description')) {
                $s->description = app(HtmlSanitizer::class)->clean($s->description);
            }
            foreach (['challenges', 'deliverables', 'technologies'] as $list) {
                if ($s->isDirty($list)) {
                    $s->{$list} = self::cleanStrings($s->{$list});
                }
            }

            if ($s->status === self::STATUS_PUBLISHED && $s->published_at === null) {
                $s->published_at = now();
            }
            $s->updated_by = auth()->id() ?? $s->updated_by;
        });

        // Navigation links reference services with a restrictive foreign key. Surface a clear
        // message instead of a database error.
        static::deleting(function (Service $s) {
            if ($s->navigationItems()->exists()) {
                throw ValidationException::withMessages([
                    'service' => 'This service is linked from site navigation. Remove those links first, or unpublish the service instead (links to unpublished services are hidden automatically).',
                ]);
            }
        });
    }

    /**
     * @param  mixed  $values
     * @return list<string>|null
     */
    private static function cleanStrings($values): ?array
    {
        if (! is_array($values)) {
            return null;
        }
        $clean = array_values(array_filter(array_map(
            fn ($v) => is_string($v) ? trim(strip_tags($v)) : (is_array($v) && isset($v['value']) ? trim(strip_tags((string) $v['value'])) : ''),
            $values,
        ), fn ($v) => $v !== ''));

        return $clean === [] ? null : $clean;
    }

    /** @param Builder<Service> $q */
    public function scopePublished(Builder $q): void
    {
        $q->where('status', self::STATUS_PUBLISHED)->where('published_at', '<=', now())->orderBy('display_order');
    }

    public function isPublished(): bool
    {
        return $this->status === self::STATUS_PUBLISHED && $this->published_at !== null && $this->published_at->lte(now());
    }

    public function publicPath(): string
    {
        return '/services/'.$this->slug;
    }

    /** @return BelongsToMany<Service, $this> */
    public function relatedServices(): BelongsToMany
    {
        // Ordering by the pivot is applied where needed (PublicContent), not here: Filament's
        // relationship select adds DISTINCT, which PostgreSQL can't combine with json columns.
        return $this->belongsToMany(self::class, 'service_related', 'service_id', 'related_service_id')
            ->withPivot('sort_order');
    }

    /** @return BelongsTo<MediaAsset, $this> */
    public function featuredImage(): BelongsTo
    {
        return $this->belongsTo(MediaAsset::class, 'featured_image_id');
    }

    /** @return HasMany<NavigationItem, $this> */
    public function navigationItems(): HasMany
    {
        return $this->hasMany(NavigationItem::class);
    }

    /** @return MorphOne<SeoMetadata, $this> */
    public function seo(): MorphOne
    {
        return $this->morphOne(SeoMetadata::class, 'seoable');
    }
}

<?php

namespace App\Modules\Portfolio\Models;

use App\Modules\Audit\Concerns\Auditable;
use App\Modules\Content\HtmlSanitizer;
use App\Modules\Content\Models\MediaAsset;
use App\Modules\Content\Models\SeoMetadata;
use App\Modules\Content\Models\Service;
use App\Modules\Identity\Permission;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\MorphOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * An industry (sector) page (spec §17–25). Capability-oriented proposed copy, like services:
 * it describes how Whizzonby could help organisations in the sector, never past engagements.
 * Related projects come from approved, published projects tagged with the industry.
 *
 * @property int $id
 * @property string $title
 * @property string $slug
 * @property ?string $eyebrow
 * @property ?string $headline
 * @property string $summary
 * @property ?string $introduction
 * @property ?list<string> $challenges
 * @property ?list<array{title:string,text?:string}> $opportunities
 * @property ?list<array{title:string,text?:string}> $solutions
 * @property ?list<array{title:string,text?:string}> $considerations
 * @property ?string $delivery_note
 * @property ?list<array{question:string,answer:string}> $faqs
 * @property ?string $cta_heading
 * @property ?string $cta_text
 * @property ?int $featured_image_id
 * @property int $display_order
 * @property string $status
 * @property ?Carbon $published_at
 */
class Industry extends Model
{
    use Auditable, SoftDeletes;

    public const STATUS_DRAFT = 'draft';

    public const STATUS_PUBLISHED = 'published';

    /** The seven target sectors (spec §17). Slugs are fixed: routes and navigation link to them. */
    public const APPROVED_SLUGS = [
        'government-public-sector', 'international-development', 'financial-services', 'education',
        'healthcare', 'retail-commerce', 'transport-logistics',
    ];

    protected $fillable = [
        'title', 'slug', 'eyebrow', 'headline', 'summary', 'introduction', 'challenges', 'opportunities', 'solutions',
        'considerations', 'delivery_note', 'faqs', 'cta_heading', 'cta_text', 'featured_image_id', 'display_order',
        'status', 'published_at',
    ];

    protected function casts(): array
    {
        return [
            'challenges' => 'array',
            'opportunities' => 'array',
            'solutions' => 'array',
            'considerations' => 'array',
            'faqs' => 'array',
            'display_order' => 'integer',
            'published_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (Industry $i) {
            $user = auth()->user();
            if ($user !== null && $i->isDirty('status') && ! $user->can(Permission::IndustriesManage->value)) {
                throw new AuthorizationException('You are not permitted to publish or unpublish industry pages.');
            }
            $html = app(HtmlSanitizer::class);
            foreach (['introduction', 'delivery_note'] as $field) {
                if ($i->isDirty($field)) {
                    $i->{$field} = $html->clean($i->{$field});
                }
            }
            if ($i->isDirty('challenges')) {
                $i->challenges = Project::cleanList($i->challenges);
            }
            foreach (['title', 'summary', 'eyebrow', 'headline', 'cta_heading', 'cta_text'] as $field) {
                if ($i->{$field} !== null) {
                    $i->{$field} = trim(strip_tags($i->{$field})) ?: null;
                }
            }
            if ($i->status === self::STATUS_PUBLISHED && $i->published_at === null) {
                $i->published_at = now();
            }
            $i->updated_by = auth()->id() ?? $i->updated_by;
        });
    }

    /** @param Builder<Industry> $q */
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
        return '/industries/'.$this->slug;
    }

    /** @return BelongsToMany<Service, $this> */
    public function services(): BelongsToMany
    {
        return $this->belongsToMany(Service::class, 'industry_service')->withPivot('sort_order');
    }

    /** @return BelongsToMany<Project, $this> */
    public function projects(): BelongsToMany
    {
        return $this->belongsToMany(Project::class, 'project_industry');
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
}

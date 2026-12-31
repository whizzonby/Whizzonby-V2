<?php

namespace App\Modules\Marketing\Models;

use App\Modules\Audit\Concerns\Auditable;
use App\Modules\Content\Models\MediaAsset;
use App\Modules\Content\Models\SeoMetadata;
use App\Modules\Content\Models\Service;
use App\Modules\Marketing\Enums\LandingPageStatus;
use App\Modules\Marketing\LandingPageContent;
use App\Modules\Portfolio\Models\Industry;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphOne;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * A campaign landing page (spec §19): structured sections, explicit indexability, approval before
 * publication. Editing a published page takes it back to Draft (off the site) until re-approved.
 *
 * @property int $id
 * @property string $slug
 * @property ?int $marketing_campaign_id
 * @property string $title
 * @property ?string $audience_label
 * @property array<string,mixed> $content
 * @property ?int $service_id
 * @property ?int $industry_id
 * @property ?int $hero_media_id
 * @property bool $indexable
 * @property LandingPageStatus $status
 * @property ?int $approved_by
 * @property ?Carbon $approved_at
 * @property ?Carbon $published_at
 * @property bool $is_fixture
 * @property-read ?Campaign $campaign
 * @property-read ?Service $service
 * @property-read ?Industry $industry
 * @property-read ?MediaAsset $heroImage
 */
class LandingPage extends Model
{
    use Auditable;

    public const CONTENT = ['slug', 'title', 'audience_label', 'content', 'service_id', 'industry_id', 'hero_media_id', 'indexable', 'marketing_campaign_id'];

    protected $fillable = self::CONTENT;

    protected $attributes = ['status' => 'draft', 'indexable' => false];

    protected function casts(): array
    {
        return ['content' => 'array', 'indexable' => 'boolean', 'status' => LandingPageStatus::class,
            'approved_at' => 'datetime', 'published_at' => 'datetime', 'is_fixture' => 'boolean'];
    }

    protected static function booted(): void
    {
        static::saving(function (LandingPage $p) {
            $p->slug = Str::slug($p->slug ?: $p->title);
            $p->content = LandingPageContent::normalise($p->content);
            $p->updated_by = auth()->id() ?? $p->updated_by;
            $p->created_by ??= auth()->id();
            if ($p->exists && $p->isDirty(self::CONTENT) && in_array($p->status, [LandingPageStatus::Approved, LandingPageStatus::Published], true)
                && ! $p->isDirty('status')) {
                $p->status = LandingPageStatus::Draft;
                $p->approved_by = null;
                $p->approved_at = null;
            }
        });
    }

    public function publicPath(): string
    {
        return '/campaigns/'.$this->slug;
    }

    /** @param Builder<LandingPage> $q */
    public function scopePublished(Builder $q): void
    {
        $q->where('status', LandingPageStatus::Published)
            // Development fixtures are never public in production, whatever their status.
            ->when(app()->isProduction(), fn (Builder $q) => $q->where('is_fixture', false));
    }

    /** @return BelongsTo<Campaign, $this> */
    public function campaign(): BelongsTo
    {
        return $this->belongsTo(Campaign::class, 'marketing_campaign_id');
    }

    /** @return BelongsTo<Service, $this> */
    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    /** @return BelongsTo<Industry, $this> */
    public function industry(): BelongsTo
    {
        return $this->belongsTo(Industry::class);
    }

    /** @return BelongsTo<MediaAsset, $this> */
    public function heroImage(): BelongsTo
    {
        return $this->belongsTo(MediaAsset::class, 'hero_media_id');
    }

    /** @return MorphOne<SeoMetadata, $this> */
    public function seo(): MorphOne
    {
        return $this->morphOne(SeoMetadata::class, 'seoable');
    }
}

<?php

namespace App\Modules\Content\Models;

use App\Modules\Audit\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Carbon;

/**
 * Per-record SEO overrides. Any model can carry one through the `seoable` morph relation.
 *
 * @property ?string $meta_title
 * @property ?string $meta_description
 * @property ?string $canonical_url
 * @property ?string $robots
 * @property ?string $og_title
 * @property ?string $og_description
 * @property ?int $og_image_id
 * @property ?Carbon $review_on
 * @property bool $sitemap_include
 * @property-read ?MediaAsset $ogImage
 */
class SeoMetadata extends Model
{
    use Auditable;

    protected $table = 'seo_metadata';

    protected $fillable = ['meta_title', 'meta_description', 'canonical_url', 'robots', 'og_title', 'og_description', 'og_image_id', 'review_on', 'sitemap_include'];

    protected function casts(): array
    {
        return ['review_on' => 'date', 'sitemap_include' => 'boolean'];
    }

    /** @return MorphTo<Model, $this> */
    public function seoable(): MorphTo
    {
        return $this->morphTo();
    }

    /** @return BelongsTo<MediaAsset, $this> */
    public function ogImage(): BelongsTo
    {
        return $this->belongsTo(MediaAsset::class, 'og_image_id');
    }
}

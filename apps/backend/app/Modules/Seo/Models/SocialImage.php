<?php

namespace App\Modules\Seo\Models;

use App\Modules\Audit\Concerns\Auditable;
use App\Modules\Content\Models\MediaAsset;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The default social sharing image for a page type (spec §45). A record's own Open Graph image
 * wins; with neither, the site's generated 1200 × 630 template is used.
 *
 * @property int $id
 * @property string $page_type home|services|industries|case_studies|products|articles|campaigns|default
 * @property ?int $media_asset_id
 * @property-read ?MediaAsset $media
 */
class SocialImage extends Model
{
    use Auditable;

    public const TYPES = ['default' => 'Default (all pages)', 'home' => 'Homepage', 'services' => 'Services', 'industries' => 'Industries',
        'case_studies' => 'Case studies', 'products' => 'Products', 'articles' => 'Insights articles', 'campaigns' => 'Campaign pages'];

    protected $table = 'seo_social_images';

    protected $fillable = ['page_type', 'media_asset_id'];

    /** @return BelongsTo<MediaAsset, $this> */
    public function media(): BelongsTo
    {
        return $this->belongsTo(MediaAsset::class, 'media_asset_id');
    }
}

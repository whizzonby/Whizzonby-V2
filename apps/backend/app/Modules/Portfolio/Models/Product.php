<?php

namespace App\Modules\Portfolio\Models;

use App\Modules\Audit\Concerns\Auditable;
use App\Modules\Content\HtmlSanitizer;
use App\Modules\Content\Models\MediaAsset;
use App\Modules\Content\Models\SeoMetadata;
use App\Modules\Portfolio\ExternalUrl;
use App\Modules\Portfolio\ProductAvailability;
use App\Modules\Portfolio\ProductPlatform;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphOne;
use Illuminate\Validation\ValidationException;

/**
 * A product Whizzonby owns, operates or is authorised to present (spec §15–16): what it does.
 * How it was engineered belongs in the linked project's case study.
 *
 * External links appear only when their "verified" flag is set; unverified destinations never
 * get a visit or install button. Store links must point at the official stores.
 *
 * @property int $id
 * @property ?int $project_id
 * @property string $name
 * @property string $slug
 * @property ?int $logo_media_id
 * @property ?string $category
 * @property ?string $summary
 * @property ?string $description
 * @property ?string $problem
 * @property ?string $audience
 * @property ?list<array{title:string,text?:string}> $features
 * @property ?list<string> $platforms
 * @property ProductAvailability $availability
 * @property ?string $availability_note
 * @property ?list<string> $highlights
 * @property ?string $website_url
 * @property bool $website_verified
 * @property ?string $app_store_url
 * @property bool $app_store_verified
 * @property ?string $play_store_url
 * @property bool $play_store_verified
 * @property bool $permission_publish
 * @property int $display_order
 */
class Product extends PortfolioRecord
{
    use Auditable;

    protected $fillable = [
        'project_id', 'name', 'slug', 'logo_media_id', 'category', 'summary', 'description', 'problem', 'audience',
        'features', 'platforms', 'availability', 'availability_note', 'highlights',
        'website_url', 'website_verified', 'app_store_url', 'app_store_verified', 'play_store_url', 'play_store_verified',
        'permission_publish', 'display_order',
    ];

    protected function casts(): array
    {
        return [
            'availability' => ProductAvailability::class,
            'features' => 'array',
            'platforms' => 'array',
            'highlights' => 'array',
            'website_verified' => 'boolean',
            'app_store_verified' => 'boolean',
            'play_store_verified' => 'boolean',
            'permission_publish' => 'boolean',
            'display_order' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (Product $p) {
            $html = app(HtmlSanitizer::class);
            foreach (['description', 'problem'] as $field) {
                if ($p->isDirty($field)) {
                    $p->{$field} = $html->clean($p->{$field});
                }
            }
            foreach (['name', 'category', 'summary', 'audience', 'availability_note'] as $field) {
                if ($p->{$field} !== null) {
                    $p->{$field} = trim(strip_tags($p->{$field})) ?: null;
                }
            }
            if ($p->isDirty('highlights')) {
                $p->highlights = Project::cleanList($p->highlights);
            }
            if ($p->isDirty('platforms')) {
                $valid = array_map(fn (ProductPlatform $pl) => $pl->value, ProductPlatform::cases());
                $p->platforms = array_values(array_intersect(is_array($p->platforms) ? $p->platforms : [], $valid)) ?: null;
            }
            $links = [
                'website_url' => null,
                'app_store_url' => ExternalUrl::APP_STORE_HOSTS,
                'play_store_url' => ExternalUrl::PLAY_STORE_HOSTS,
            ];
            foreach ($links as $field => $hosts) {
                if (filled($p->{$field}) && ! ExternalUrl::isSafe($p->{$field}, $hosts)) {
                    throw ValidationException::withMessages([$field => 'This link is not an accepted https:// address.']);
                }
            }
            $p->updated_by = auth()->id() ?? $p->updated_by;
        });
    }

    public function materialClaims(): array
    {
        return $this->only([
            'project_id', 'name', 'slug', 'logo_media_id', 'category', 'summary', 'description', 'problem', 'audience',
            'features', 'platforms', 'availability_note', 'highlights',
            'website_url', 'website_verified', 'app_store_url', 'app_store_verified', 'play_store_url', 'play_store_verified',
            'permission_publish',
        ]) + ['availability' => $this->availability->value];
    }

    public function approvalBlockers(): array
    {
        $blockers = [];
        foreach (['summary' => 'Add a summary.', 'description' => 'Describe what the product does.', 'audience' => 'Describe the intended audience.'] as $field => $message) {
            if (blank($this->{$field})) {
                $blockers[] = $message;
            }
        }
        if (! $this->permission_publish) {
            $blockers[] = 'Permission to present this product has not been confirmed.';
        }
        $logo = $this->logo_media_id ? MediaAsset::query()->find($this->logo_media_id) : null;
        if ($logo !== null && $logo->is_fixture) {
            $blockers[] = 'The logo is a development fixture. Replace it with the real, approved logo.';
        }

        return $blockers;
    }

    public function publicPath(): string
    {
        return '/products/'.$this->slug;
    }

    /** @return BelongsTo<Project, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /** @return BelongsTo<MediaAsset, $this> */
    public function logo(): BelongsTo
    {
        return $this->belongsTo(MediaAsset::class, 'logo_media_id');
    }

    /** @return MorphOne<SeoMetadata, $this> */
    public function seo(): MorphOne
    {
        return $this->morphOne(SeoMetadata::class, 'seoable');
    }
}

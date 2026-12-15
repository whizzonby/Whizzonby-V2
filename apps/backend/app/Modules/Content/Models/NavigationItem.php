<?php

namespace App\Modules\Content\Models;

use App\Modules\Audit\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $navigation_menu_id
 * @property ?int $parent_id
 * @property string $label
 * @property string $link_type
 * @property ?int $page_id
 * @property ?string $url
 * @property int $sort_order
 * @property bool $is_visible
 * @property bool $open_in_new_tab
 * @property-read ?Page $page
 * @property-read ?Service $service
 * @property ?int $service_id
 * @property string $style
 */
class NavigationItem extends Model
{
    use Auditable;

    public const LINK_PAGE = 'page';

    public const LINK_URL = 'url';

    public const LINK_SERVICE = 'service';

    public const STYLE_LINK = 'link';

    /** Rendered as the header's call-to-action button (e.g. "Contact us"). */
    public const STYLE_CTA = 'cta';

    protected $fillable = ['navigation_menu_id', 'parent_id', 'label', 'link_type', 'page_id', 'service_id', 'url', 'sort_order', 'is_visible', 'open_in_new_tab', 'style'];

    protected function casts(): array
    {
        return ['is_visible' => 'boolean', 'open_in_new_tab' => 'boolean', 'sort_order' => 'integer'];
    }

    /** @return BelongsTo<NavigationMenu, $this> */
    public function menu(): BelongsTo
    {
        return $this->belongsTo(NavigationMenu::class, 'navigation_menu_id');
    }

    /** @return BelongsTo<NavigationItem, $this> */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    /** @return HasMany<NavigationItem, $this> */
    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')->orderBy('sort_order');
    }

    /** @return BelongsTo<Page, $this> */
    public function page(): BelongsTo
    {
        return $this->belongsTo(Page::class);
    }

    /** @return BelongsTo<Service, $this> */
    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    /**
     * The link target, or null if the item can't be shown publicly (hidden,
     * links to an unpublished or deleted page, or has a disallowed URL).
     */
    public function resolvedHref(): ?string
    {
        if (! $this->is_visible) {
            return null;
        }

        if ($this->link_type === self::LINK_PAGE) {
            return $this->page?->isPublished() ? $this->page->publicPath() : null;
        }

        if ($this->link_type === self::LINK_SERVICE) {
            return $this->service?->isPublished() ? $this->service->publicPath() : null;
        }

        return self::isSafeUrl($this->url) ? $this->url : null;
    }

    /** Allows site-relative paths and https URLs only. Blocks javascript:, data: and protocol-relative URLs. */
    public static function isSafeUrl(?string $url): bool
    {
        if ($url === null || $url === '') {
            return false;
        }

        if (str_starts_with($url, '/') && ! str_starts_with($url, '//')) {
            return true;
        }

        return str_starts_with(strtolower($url), 'https://') && filter_var($url, FILTER_VALIDATE_URL) !== false;
    }
}

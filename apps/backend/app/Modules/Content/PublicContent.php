<?php

namespace App\Modules\Content;

use App\Modules\Content\Models\MediaAsset;
use App\Modules\Content\Models\Page;
use App\Modules\Content\Models\Service;
use Illuminate\Support\Facades\Cache;

/**
 * Read model for published website content (services and CMS pages).
 *
 * Unpublished, scheduled and soft-deleted records are never returned. Images are only included
 * when the media asset is public. Cached under a version key that is bumped on every content
 * change (see AppServiceProvider), so updates appear immediately.
 */
class PublicContent
{
    private const VERSION_KEY = 'public-content:version';

    private const TTL_MINUTES = 10;

    public static function bump(): void
    {
        Cache::forever(self::VERSION_KEY, (int) Cache::get(self::VERSION_KEY, 1) + 1);
    }

    /** A cache key that changes whenever any public content changes (shared with the portfolio). */
    public static function versionedKey(string $suffix): string
    {
        return 'public-content:v'.Cache::get(self::VERSION_KEY, 1).':'.$suffix;
    }

    private function key(string $suffix): string
    {
        return self::versionedKey($suffix);
    }

    /** @return list<array<string,mixed>> */
    public function services(): array
    {
        return Cache::remember($this->key('services'), now()->addMinutes(self::TTL_MINUTES), fn () => Service::query()
            ->published()->with('featuredImage')->get()
            ->map(fn (Service $s) => $this->serviceSummary($s))->values()->all());
    }

    /** @return array<string,mixed>|null */
    public function service(string $slug): ?array
    {
        return Cache::remember($this->key("service:$slug"), now()->addMinutes(self::TTL_MINUTES), function () use ($slug) {
            $s = Service::query()->published()->where('slug', $slug)
                ->with(['featuredImage', 'seo', 'relatedServices' => fn ($q) => $q->published()->reorder()->orderBy('service_related.sort_order')])
                ->first();

            return $s ? $this->serviceDetail($s) : null;
        });
    }

    /** @return array<string,mixed>|null */
    public function page(string $slug): ?array
    {
        return Cache::remember($this->key("page:$slug"), now()->addMinutes(self::TTL_MINUTES), function () use ($slug) {
            $p = Page::query()->published()->where('slug', $slug)->with(['featuredImage', 'seo'])->first();

            return $p ? $this->pageDetail($p) : null;
        });
    }

    /** Published routes for the sitemap. @return list<array{path:string,updated_at:string}> */
    public function sitemapEntries(): array
    {
        return Cache::remember($this->key('sitemap'), now()->addMinutes(self::TTL_MINUTES), function () {
            $services = Service::query()->published()->get(['slug', 'updated_at'])
                ->map(fn (Service $s) => ['path' => $s->publicPath(), 'updated_at' => $s->updated_at?->toIso8601String()]);
            $pages = Page::query()->published()->get(['slug', 'updated_at'])
                ->map(fn (Page $p) => ['path' => $p->publicPath(), 'updated_at' => $p->updated_at?->toIso8601String()]);

            return $services->concat($pages)->values()->all();
        });
    }

    /** @return array<string,mixed> */
    private function serviceSummary(Service $s): array
    {
        return [
            'title' => $s->title,
            'slug' => $s->slug,
            'eyebrow' => $s->eyebrow,
            'summary' => $s->summary,
            'image' => $this->image($s->featuredImage),
        ];
    }

    /** @return array<string,mixed> */
    private function serviceDetail(Service $s): array
    {
        return $this->serviceSummary($s) + [
            'headline' => $s->headline,
            'description' => $s->description,
            'challenges' => $s->challenges ?? [],
            'capabilities' => $s->capabilities ?? [],
            'deliverables' => $s->deliverables ?? [],
            'technologies' => $s->technologies ?? [],
            'engagement_models' => $s->engagement_models ?? [],
            'faqs' => $s->faqs ?? [],
            'related' => $s->relatedServices->map(fn (Service $r) => [
                'title' => $r->title, 'slug' => $r->slug, 'summary' => $r->summary,
            ])->values()->all(),
            'seo' => $this->seo($s->seo),
            'updated_at' => $s->updated_at?->toIso8601String(),
        ];
    }

    /** @return array<string,mixed> */
    private function pageDetail(Page $p): array
    {
        $sections = array_map(fn (array $section) => $this->resolvePublicSection($section), $p->sections ?? []);

        return [
            'title' => $p->title,
            'slug' => $p->slug,
            'type' => $p->type,
            'summary' => $p->summary,
            'introduction' => $p->introduction,
            'body' => $p->body,
            'sections' => $sections,
            'image' => $this->image($p->featuredImage),
            'seo' => $this->seo($p->seo),
            'published_at' => $p->published_at?->toIso8601String(),
            'updated_at' => $p->updated_at?->toIso8601String(),
        ];
    }

    /**
     * Replaces internal references (media ids, service slugs) with public representations.
     * Also used for case study sections (Sprint 3).
     *
     * @param  array{type:string,data:array<string,mixed>}  $section
     * @return array{type:string,data:array<string,mixed>}
     */
    public function resolvePublicSection(array $section): array
    {
        $data = $section['data'];

        if (isset($data['image_id'])) {
            $data['image'] = $this->image(MediaAsset::query()->find($data['image_id']));
            unset($data['image_id']);
        }

        if ($section['type'] === 'service_overview') {
            $query = Service::query()->published();
            if (! empty($data['service_slugs'])) {
                $query->whereIn('slug', $data['service_slugs']);
            }
            $data['services'] = $query->with('featuredImage')->get()->map(fn (Service $s) => $this->serviceSummary($s))->values()->all();
            unset($data['service_slugs']);
        }

        return ['type' => $section['type'], 'data' => $data];
    }

    /** @return array<string,mixed>|null */
    private function image(?MediaAsset $m): ?array
    {
        return self::presentImage($m);
    }

    /** A public image for API payloads, or null for private, deleted or missing media. @return array<string,mixed>|null */
    public static function presentImage(?MediaAsset $m): ?array
    {
        if ($m === null || $m->isPrivate() || $m->trashed()) {
            return null;
        }

        return [
            'url' => $m->publicUrl(),
            'alt' => $m->alt_text ?? '',
            'width' => $m->width,
            'height' => $m->height,
            'caption' => $m->caption,
            'credit' => $m->creator,
        ];
    }

    /** @return array<string,mixed>|null */
    private function seo(?Models\SeoMetadata $seo): ?array
    {
        return self::presentSeo($seo);
    }

    /** SEO overrides, including Open Graph (Sprint 6 §45). @return array<string,mixed>|null */
    public static function presentSeo(?Models\SeoMetadata $seo): ?array
    {
        if ($seo === null) {
            return null;
        }
        $og = $seo->og_image_id ? self::presentImage($seo->ogImage) : null;

        return array_filter([
            'title' => $seo->meta_title,
            'description' => $seo->meta_description,
            'canonical' => $seo->canonical_url,
            'robots' => $seo->robots,
            'og_title' => $seo->og_title ?? null,
            'og_description' => $seo->og_description ?? null,
            'og_image' => $og,
        ]);
    }
}

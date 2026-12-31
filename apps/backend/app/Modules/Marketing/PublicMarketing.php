<?php

namespace App\Modules\Marketing;

use App\Modules\Content\PublicContent;
use App\Modules\Content\Routes\PublicRouteProvider;
use App\Modules\Marketing\Models\LandingPage;
use App\Modules\Portfolio\PublicPortfolio;
use Illuminate\Support\Facades\Cache;

/**
 * Public read model for campaign landing pages (spec §19) and their route-manifest entries. Only
 * published pages; "approved experience" resolves only to approved, published case studies; the
 * page's indexability is explicit and drives the sitemap and robots meta.
 */
class PublicMarketing implements PublicRouteProvider
{
    /** @return array<string,mixed>|null */
    public function landingPage(string $slug): ?array
    {
        return Cache::remember(PublicContent::versionedKey("landing:{$slug}"), now()->addMinutes(10), function () use ($slug) {
            $p = LandingPage::query()->published()->with(['campaign', 'service', 'industry', 'heroImage', 'seo'])->where('slug', $slug)->first();
            if ($p === null) {
                return null;
            }
            $caseStudies = app(PublicPortfolio::class)->snapshot()['case_studies'];
            $experience = collect($p->content['experience']['case_study_slugs'] ?? [])
                ->map(fn ($s) => isset($caseStudies[$s]) ? ['title' => $caseStudies[$s]['title'], 'summary' => $caseStudies[$s]['summary'] ?? null,
                    'href' => $caseStudies[$s]['href']] : null)->filter()->values()->all();
            $content = $p->content;
            $content['experience']['items'] = $experience;
            unset($content['experience']['case_study_slugs']);

            return [
                'slug' => $p->slug,
                'title' => $p->title,
                'audience_label' => $p->audience_label,
                'content' => $content,
                'campaign' => $p->campaign?->slug,
                'service' => $p->service && $p->service->isPublished() ? ['title' => $p->service->title, 'slug' => $p->service->slug] : null,
                'industry' => $p->industry && $p->industry->isPublished() ? ['title' => $p->industry->title, 'slug' => $p->industry->slug] : null,
                'image' => PublicContent::presentImage($p->heroImage),
                'indexable' => $p->indexable,
                'seo' => PublicContent::presentSeo($p->seo) ?? [],
                'updated_at' => $p->updated_at?->toIso8601String(),
            ];
        });
    }

    public function paths(): array
    {
        return LandingPage::query()->published()->pluck('slug')->map(fn ($s) => "/campaigns/{$s}")->all();
    }

    public function redirects(): array
    {
        return [];
    }

    /** @return list<array{path:string,updated_at:?string}> */
    public function sitemapEntries(): array
    {
        return LandingPage::query()->published()->where('indexable', true)->get(['slug', 'updated_at'])
            ->map(fn ($p) => ['path' => "/campaigns/{$p->slug}", 'updated_at' => $p->updated_at?->toIso8601String()])->all();
    }
}

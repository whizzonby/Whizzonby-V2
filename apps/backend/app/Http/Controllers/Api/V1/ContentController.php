<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Responses\ApiResponse;
use App\Modules\Content\PublicContent;
use App\Modules\Content\Routes\PublicRoutes;
use App\Modules\Insights\PublicInsights;
use App\Modules\Marketing\PublicMarketing;
use App\Modules\Portfolio\PublicPortfolio;
use App\Modules\Procurement\PublicProcurement;
use App\Modules\Seo\Models\SocialImage;
use App\Modules\Seo\SeoAudit;
use App\Modules\Settings\Models\SiteSetting;
use Illuminate\Http\JsonResponse;

/** Published website content. Anything unpublished, scheduled or deleted returns 404. */
class ContentController
{
    private const CACHE = 'public, max-age=60, stale-while-revalidate=300';

    public function services(PublicContent $content): JsonResponse
    {
        return ApiResponse::ok($content->services())->header('Cache-Control', self::CACHE);
    }

    public function service(string $slug, PublicContent $content): JsonResponse
    {
        $service = $this->validSlug($slug) ? $content->service($slug) : null;

        return $service === null
            ? ApiResponse::error('not_found', 'The requested resource was not found.', 404)
            : ApiResponse::ok($service)->header('Cache-Control', self::CACHE);
    }

    public function page(string $slug, PublicContent $content): JsonResponse
    {
        $page = $this->validSlug($slug) ? $content->page($slug) : null;

        return $page === null
            ? ApiResponse::error('not_found', 'The requested resource was not found.', 404)
            : ApiResponse::ok($page)->header('Cache-Control', self::CACHE);
    }

    public function sitemap(PublicContent $content, PublicPortfolio $portfolio, PublicProcurement $procurement): JsonResponse
    {
        // Records marked noindex or excluded in the SEO centre never appear (Sprint 6 §43).
        $excluded = collect(app(SeoAudit::class)->records())->where('in_sitemap', false)->pluck('path')->flip();
        $entries = [...$content->sitemapEntries(), ...$portfolio->sitemapEntries(), ...$procurement->sitemapEntries(),
            ...app(PublicInsights::class)->sitemapEntries(),
            ...app(PublicMarketing::class)->sitemapEntries()];

        return ApiResponse::ok(array_values(array_filter($entries, fn ($e) => ! $excluded->has($e['path']))))->header('Cache-Control', self::CACHE);
    }

    /** Default sharing image per page type (Sprint 6 §45); null means the generated template is used. */
    public function socialImages(): JsonResponse
    {
        $out = [];
        foreach (SocialImage::query()->with('media')->get() as $s) {
            $out[$s->page_type] = PublicContent::presentImage($s->media);
        }

        return ApiResponse::ok($out)->header('Cache-Control', self::CACHE);
    }

    /**
     * The public route manifest (ADR-046): published detail paths and active redirects, used by the
     * Next.js Proxy to return real 404 and redirect statuses before rendering. No-store, because
     * the Proxy keeps its own short in-memory copy and is invalidated on revalidation.
     */
    public function routes(PublicRoutes $routes): JsonResponse
    {
        return ApiResponse::ok($routes->manifest())->header('Cache-Control', 'no-store');
    }

    /**
     * Data for /.well-known/security.txt. Returns 404 unless a security contact has been
     * verified AND made public, so no invented contact is ever published.
     */
    public function securityContact(): JsonResponse
    {
        $s = SiteSetting::query()->where(['group' => 'contact', 'key' => 'security_email'])->first();
        if ($s === null || ! $s->isPublished()) {
            return ApiResponse::error('not_found', 'The requested resource was not found.', 404);
        }

        return ApiResponse::ok(['contact' => 'mailto:'.$s->value, 'verified_at' => $s->verified_at?->toIso8601String()])
            ->header('Cache-Control', self::CACHE);
    }

    private function validSlug(string $slug): bool
    {
        return (bool) preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $slug) && strlen($slug) <= 160;
    }
}

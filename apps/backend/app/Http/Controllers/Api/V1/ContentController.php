<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Responses\ApiResponse;
use App\Modules\Content\PublicContent;
use App\Modules\Portfolio\PublicPortfolio;
use App\Modules\Procurement\PublicProcurement;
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
        return ApiResponse::ok([...$content->sitemapEntries(), ...$portfolio->sitemapEntries(), ...$procurement->sitemapEntries()])->header('Cache-Control', self::CACHE);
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

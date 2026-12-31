<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Middleware\ResolveClientIp;
use App\Http\Responses\ApiResponse;
use App\Modules\Insights\InsightsPreview;
use App\Modules\Portfolio\ImplementationStatus;
use App\Modules\Portfolio\Models\PreviewToken;
use App\Modules\Portfolio\PortfolioPreview;
use App\Modules\Portfolio\ProjectClassification;
use App\Modules\Portfolio\PublicPortfolio;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * Portfolio, products and industries (Sprint 3 §34). Read-only; only published, approved
 * content (see PublicPortfolio). Fields are allowlisted by PortfolioPresenter.
 */
class PortfolioController
{
    private const CACHE = 'public, max-age=60, stale-while-revalidate=300';

    private const SLUG = 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/';

    public function projects(Request $request, PublicPortfolio $portfolio): JsonResponse
    {
        $filters = $this->validated($request, [
            'service' => ['nullable', 'string', 'max:80', self::SLUG],
            'industry' => ['nullable', 'string', 'max:80', self::SLUG],
            'technology' => ['nullable', 'string', 'max:80', self::SLUG],
            'classification' => ['nullable', Rule::enum(ProjectClassification::class)],
            'status' => ['nullable', Rule::enum(ImplementationStatus::class)],
            'q' => ['nullable', 'string', 'max:100'],
            'featured' => ['nullable', 'boolean'],
            'page' => ['nullable', 'integer', 'min:1', 'max:1000'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:48'],
        ]);
        if ($filters instanceof JsonResponse) {
            return $filters;
        }

        $result = $portfolio->projects($filters, (int) ($filters['page'] ?? 1), (int) ($filters['per_page'] ?? 12));

        return ApiResponse::ok($result['data'], ['pagination' => $result['meta'], 'facets' => $portfolio->facets()])
            ->header('Cache-Control', self::CACHE);
    }

    public function project(string $slug, PublicPortfolio $portfolio): JsonResponse
    {
        return $this->one($this->validSlug($slug) ? $portfolio->project($slug) : null);
    }

    public function caseStudies(Request $request, PublicPortfolio $portfolio): JsonResponse
    {
        $filters = $this->validated($request, [
            'service' => ['nullable', 'string', 'max:80', self::SLUG],
            'industry' => ['nullable', 'string', 'max:80', self::SLUG],
            'page' => ['nullable', 'integer', 'min:1', 'max:1000'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:48'],
        ]);
        if ($filters instanceof JsonResponse) {
            return $filters;
        }
        $result = $portfolio->caseStudies($filters, (int) ($filters['page'] ?? 1), (int) ($filters['per_page'] ?? 12));

        return ApiResponse::ok($result['data'], ['pagination' => $result['meta']])->header('Cache-Control', self::CACHE);
    }

    public function caseStudy(string $slug, PublicPortfolio $portfolio): JsonResponse
    {
        return $this->one($this->validSlug($slug) ? $portfolio->caseStudy($slug) : null);
    }

    public function products(PublicPortfolio $portfolio): JsonResponse
    {
        return ApiResponse::ok($portfolio->products())->header('Cache-Control', self::CACHE);
    }

    public function product(string $slug, PublicPortfolio $portfolio): JsonResponse
    {
        return $this->one($this->validSlug($slug) ? $portfolio->product($slug) : null);
    }

    public function industries(PublicPortfolio $portfolio): JsonResponse
    {
        return ApiResponse::ok($portfolio->industries())->header('Cache-Control', self::CACHE);
    }

    public function industry(string $slug, PublicPortfolio $portfolio): JsonResponse
    {
        return $this->one($this->validSlug($slug) ? $portfolio->industry($slug) : null);
    }

    /**
     * Draft preview for an administrator's expiring token. Only the Next.js server may redeem
     * tokens (internal token required), so a leaked link can't be used against the API directly.
     * Never cached.
     */
    public function preview(Request $request, string $token, PortfolioPreview $preview): JsonResponse
    {
        $previewToken = ResolveClientIp::hasInternalToken($request) ? PreviewToken::findValid($token) : null;
        // Portfolio, then Insights (Sprint 6): the token's record type decides which builder answers.
        $payload = $previewToken ? ($preview->build($previewToken, $token) ?? app(InsightsPreview::class)->build($previewToken)) : null;
        if ($payload === null) {
            return ApiResponse::error('not_found', 'The requested resource was not found.', 404)->header('Cache-Control', 'no-store');
        }
        $previewToken->forceFill(['last_used_at' => now()])->save();

        return ApiResponse::ok($payload, ['expires_at' => $previewToken->expires_at->toIso8601String()])
            ->header('Cache-Control', 'private, no-store')
            ->header('X-Robots-Tag', 'noindex, nofollow');
    }

    /**
     * @param  array<string,mixed>  $rules
     * @return array<string,mixed>|JsonResponse
     */
    private function validated(Request $request, array $rules): array|JsonResponse
    {
        $validator = Validator::make($request->query(), $rules);
        if ($validator->fails()) {
            return ApiResponse::error('validation_failed', 'The filters are not valid.', 422, $validator->errors()->toArray());
        }

        return $validator->validated();
    }

    /** @param array<string,mixed>|null $item */
    private function one(?array $item): JsonResponse
    {
        return $item === null
            ? ApiResponse::error('not_found', 'The requested resource was not found.', 404)
            : ApiResponse::ok($item)->header('Cache-Control', self::CACHE);
    }

    private function validSlug(string $slug): bool
    {
        return (bool) preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $slug) && strlen($slug) <= 160;
    }
}

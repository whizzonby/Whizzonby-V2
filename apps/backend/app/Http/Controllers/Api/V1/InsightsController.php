<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Responses\ApiResponse;
use App\Modules\Insights\Enums\ArticleType;
use App\Modules\Insights\PublicInsights;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * Public Insights endpoints (Sprint 6). Live content only; explicit field allowlists from
 * PublicInsights. Unknown or unpublished slugs are 404.
 */
class InsightsController
{
    private const CACHE = 'public, max-age=60, stale-while-revalidate=300';

    private const SLUG = 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/|max:160';

    public function index(Request $request, PublicInsights $insights): JsonResponse
    {
        $v = Validator::make($request->query(), [
            'topic' => ['nullable', 'string', self::SLUG],
            'type' => ['nullable', Rule::in(array_column(ArticleType::cases(), 'value'))],
            'page' => ['nullable', 'integer', 'min:1', 'max:500'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:48'],
            'featured' => ['nullable', 'boolean'],
            'related_type' => ['nullable', Rule::in(['service', 'industry', 'case_study', 'procurement'])],
            'related_slug' => ['nullable', 'string', self::SLUG],
        ]);
        if ($v->fails()) {
            return ApiResponse::error('validation_failed', 'The filters are not valid.', 422, $v->errors()->toArray());
        }
        $q = $v->validated();
        if (! empty($q['featured'])) {
            return ApiResponse::ok($insights->featured((int) ($q['per_page'] ?? 3)))->header('Cache-Control', self::CACHE);
        }
        if (! empty($q['related_type'])) {
            return ApiResponse::ok($insights->relatedTo($q['related_type'], (string) ($q['related_slug'] ?? ''), (int) ($q['per_page'] ?? 3)))
                ->header('Cache-Control', self::CACHE);
        }
        $result = $insights->index($q['topic'] ?? null, $q['type'] ?? null, (int) ($q['page'] ?? 1), (int) ($q['per_page'] ?? 12));

        return ApiResponse::ok($result['items'], ['pagination' => $result['pagination'], 'topics' => $insights->topics()])
            ->header('Cache-Control', self::CACHE);
    }

    public function show(string $slug, PublicInsights $insights): JsonResponse
    {
        return $this->one($this->valid($slug) ? $insights->article($slug) : null);
    }

    public function topics(PublicInsights $insights): JsonResponse
    {
        return ApiResponse::ok($insights->topics())->header('Cache-Control', self::CACHE);
    }

    public function topic(Request $request, string $slug, PublicInsights $insights): JsonResponse
    {
        $page = max(1, min(500, (int) $request->query('page', '1')));

        return $this->one($this->valid($slug) ? $insights->topic($slug, $page) : null);
    }

    public function author(string $slug, PublicInsights $insights): JsonResponse
    {
        return $this->one($this->valid($slug) ? $insights->author($slug) : null);
    }

    private function valid(string $slug): bool
    {
        return (bool) preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $slug) && strlen($slug) <= 160;
    }

    /** @param array<string,mixed>|null $item */
    private function one(?array $item): JsonResponse
    {
        return $item === null
            ? ApiResponse::error('not_found', 'The requested resource was not found.', 404)->header('Cache-Control', self::CACHE)
            : ApiResponse::ok($item)->header('Cache-Control', self::CACHE);
    }
}

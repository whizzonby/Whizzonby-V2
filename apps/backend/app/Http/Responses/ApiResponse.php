<?php

namespace App\Http\Responses;

use App\Http\Middleware\AssignRequestId;
use Illuminate\Http\JsonResponse;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * The single place that shapes /api/v1 response envelopes. See docs/api/API_CONVENTIONS.md.
 *
 *   Success:   { "data": ..., "meta": { "request_id": "..." } }
 *   Paginated: { "data": [...], "meta": { "request_id", "pagination": {...} }, "links": {...} }
 *   Error:     { "error": { "code", "message", "details"? }, "meta": { "request_id" } }
 */
final class ApiResponse
{
    /** @param array<string,mixed> $meta */
    public static function ok(mixed $data, array $meta = [], int $status = 200): JsonResponse
    {
        return response()->json(['data' => $data, 'meta' => self::meta($meta)], $status);
    }

    /** @param LengthAwarePaginator<int, mixed> $page */
    public static function paginated(LengthAwarePaginator $page, mixed $items): JsonResponse
    {
        return response()->json([
            'data' => $items,
            'meta' => self::meta(['pagination' => [
                'current_page' => $page->currentPage(),
                'per_page' => $page->perPage(),
                'total' => $page->total(),
                'last_page' => $page->lastPage(),
            ]]),
            'links' => [
                'first' => $page->url(1),
                'prev' => $page->previousPageUrl(),
                'next' => $page->nextPageUrl(),
                'last' => $page->url($page->lastPage()),
            ],
        ]);
    }

    /** @param array<string,mixed>|null $details */
    public static function error(string $code, string $message, int $status, ?array $details = null): JsonResponse
    {
        $error = ['code' => $code, 'message' => $message];
        if ($details !== null) {
            $error['details'] = $details;
        }

        return response()->json(['error' => $error, 'meta' => self::meta()], $status);
    }

    /**
     * @param  array<string,mixed>  $extra
     * @return array<string,mixed>
     */
    private static function meta(array $extra = []): array
    {
        return ['request_id' => request()->attributes->get(AssignRequestId::ATTRIBUTE)] + $extra;
    }
}

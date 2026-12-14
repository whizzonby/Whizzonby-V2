<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Responses\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Liveness/readiness check for load balancers and uptime monitors.
 *
 * Returns only "ok" or "degraded". Hostnames, versions, error messages and the name of the
 * failing dependency are never returned; failures go to the log with the request ID instead.
 */
class HealthController
{
    public function __invoke(): JsonResponse
    {
        $healthy = $this->check('database', fn () => DB::connection()->getPdo()->query('select 1'))
            && $this->check('cache', function () {
                Cache::put('health:probe', 1, 10);

                return Cache::get('health:probe') === 1 ?: throw new \RuntimeException('cache read mismatch');
            });

        return ApiResponse::ok(
            ['status' => $healthy ? 'ok' : 'degraded'],
            status: $healthy ? 200 : 503,
        )->header('Cache-Control', 'no-store');
    }

    private function check(string $name, callable $probe): bool
    {
        try {
            $probe();

            return true;
        } catch (Throwable $e) {
            Log::warning('Health check failed', ['dependency' => $name, 'exception' => $e::class]);

            return false;
        }
    }
}

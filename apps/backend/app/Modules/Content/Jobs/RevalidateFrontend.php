<?php

namespace App\Modules\Content\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Tells the Next.js server to revalidate cached website data after published content changes.
 * Optional: when FRONTEND_INTERNAL_URL / FRONTEND_REVALIDATE_SECRET aren't set, Next.js picks up
 * changes when its own short cache lifetime expires (minutes).
 */
class RevalidateFrontend implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [10, 60];

    /** Collapses bursts of edits into a single request per tag set. */
    public int $uniqueFor = 10;

    /** @param list<string> $tags */
    public function __construct(public readonly array $tags) {}

    public function uniqueId(): string
    {
        return implode(',', $this->tags);
    }

    public function handle(): void
    {
        $url = config('whizzonby.frontend_revalidate.url');
        $secret = config('whizzonby.frontend_revalidate.secret');
        if (blank($url) || blank($secret)) {
            return;
        }

        try {
            Http::timeout(5)
                ->withHeaders(['X-Revalidate-Secret' => $secret])
                ->post(rtrim((string) $url, '/').'/api/revalidate', ['tags' => $this->tags])
                ->throw();
        } catch (\Throwable $e) {
            // On a real queue, rethrow so the job retries with backoff. On the synchronous driver
            // the job runs inside the admin's save request: a frontend that is down must never
            // make saving content fail (the frontend cache expires on its own within minutes).
            if ($this->job !== null && $this->job->getConnectionName() !== 'sync') {
                throw $e;
            }
            Log::warning('Frontend revalidation failed; the website will refresh when its cache expires', ['exception' => $e::class]);
        }
    }

    public static function tags(string ...$tags): void
    {
        if (blank(config('whizzonby.frontend_revalidate.url'))) {
            return;
        }
        try {
            self::dispatch(array_values(array_unique($tags)))->afterCommit();
        } catch (\Throwable $e) {
            Log::warning('Could not queue frontend revalidation', ['exception' => $e::class]);
        }
    }
}

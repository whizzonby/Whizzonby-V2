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
 *
 * Delivery (Sprint 5 §3.2, ADR-038):
 * 1. Tags changed during a request or console command are collected and sent **once, straight
 *    after the response** (or when the command finishes). This doesn't depend on a queue worker,
 *    so the next visitor gets fresh content, including after a withdrawal.
 * 2. If that immediate request fails (the frontend is down), the job is queued and retried with
 *    backoff. A save never fails because of the frontend (ADR-027).
 *
 * The Next.js webhook expires the tags immediately (`expire: 0`), so the first request after a
 * change is never served stale content.
 */
class RevalidateFrontend implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [10, 60];

    /** Collapses bursts of edits into a single request per tag set. */
    public int $uniqueFor = 10;

    /** @var list<string> tags waiting to be sent at the end of this request or command */
    private static array $pending = [];

    private static bool $flushScheduled = false;

    /** @param list<string> $tags */
    public function __construct(public readonly array $tags) {}

    public function uniqueId(): string
    {
        return implode(',', $this->tags);
    }

    /** Queued retry: rethrows so the queue backs off and tries again. */
    public function handle(): void
    {
        $this->send();
    }

    /** @throws \Throwable when the frontend can't be reached */
    public function send(): void
    {
        $url = config('whizzonby.frontend_revalidate.url');
        $secret = config('whizzonby.frontend_revalidate.secret');
        if (blank($url) || blank($secret)) {
            return;
        }

        Http::timeout(5)
            ->withHeaders(['X-Revalidate-Secret' => $secret])
            ->post(rtrim((string) $url, '/').'/api/revalidate', ['tags' => $this->tags])
            ->throw();
    }

    /** Records tags to revalidate; they are sent once when the current request or command ends. */
    public static function tags(string ...$tags): void
    {
        if (blank(config('whizzonby.frontend_revalidate.url'))) {
            return;
        }
        self::$pending = array_values(array_unique([...self::$pending, ...$tags]));
        if (! self::$flushScheduled) {
            self::$flushScheduled = true;
            app()->terminating(static fn () => self::flush());
        }
    }

    /**
     * Sends the collected tags now. Called automatically at the end of the request or command;
     * console commands that must leave the website consistent before they exit (fixtures) and
     * tests call it directly.
     */
    public static function flush(): void
    {
        $tags = self::$pending;
        self::$pending = [];
        self::$flushScheduled = false;
        if ($tags === []) {
            return;
        }
        try {
            (new self($tags))->send();
        } catch (\Throwable $e) {
            Log::warning('Frontend revalidation failed; queued for retry', ['exception' => $e::class]);
            try {
                self::dispatch($tags);
            } catch (\Throwable $e) {
                Log::warning('Could not queue frontend revalidation; the website will refresh when its cache expires', ['exception' => $e::class]);
            }
        }
    }

    /** @return list<string> */
    public static function pending(): array
    {
        return self::$pending;
    }
}

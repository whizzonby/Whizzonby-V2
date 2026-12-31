<?php

namespace App\Modules\Analytics\Console;

use App\Modules\Analytics\Models\AnalyticsEvent;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Rolls raw analytics events into daily counts (day × event × path × source × medium × campaign),
 * then deletes raw events older than the retention period (ADR-050). Re-running a day replaces its
 * counts, so the job is idempotent. Fixture events aggregate separately (is_fixture) and never mix
 * with real data.
 */
class AggregateAnalytics extends Command
{
    protected $signature = 'analytics:aggregate {--days=2 : How many recent days to (re)aggregate}';

    protected $description = 'Aggregate analytics events into daily counts and prune old raw events';

    public function handle(): int
    {
        $days = max(1, (int) $this->option('days'));
        for ($i = $days - 1; $i >= 0; $i--) {
            $this->aggregate(now()->subDays($i)->startOfDay());
        }
        $cutoff = now()->subDays((int) config('whizzonby.analytics.raw_retention_days', 30))->startOfDay();
        $pruned = AnalyticsEvent::query()->where('created_at', '<', $cutoff)->delete();
        $this->info("Aggregated {$days} day(s); pruned {$pruned} raw event(s) older than {$cutoff->toDateString()}.");

        return self::SUCCESS;
    }

    private function aggregate(Carbon $day): void
    {
        DB::transaction(function () use ($day) {
            DB::table('analytics_daily')->where('day', $day->toDateString())->delete();
            $rows = AnalyticsEvent::query()->toBase()->whereBetween('created_at', [$day, $day->copy()->endOfDay()])
                ->selectRaw("event, coalesce(path, '') as path, coalesce(utm_source, '') as source, coalesce(utm_medium, '') as medium, coalesce(utm_campaign, '') as campaign, is_fixture, count(*) as c")
                ->groupBy('event', 'path', 'utm_source', 'utm_medium', 'utm_campaign', 'is_fixture')->get();
            foreach ($rows->chunk(500) as $chunk) {
                DB::table('analytics_daily')->insert($chunk->map(fn ($r) => ['day' => $day->toDateString(), 'event' => $r->event, 'path' => $r->path,
                    'source' => $r->source, 'medium' => $r->medium, 'campaign' => $r->campaign, 'count' => (int) $r->c, 'is_fixture' => (bool) $r->is_fixture])->all());
            }
        });
    }
}

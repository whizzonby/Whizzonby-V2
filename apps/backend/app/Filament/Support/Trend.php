<?php

namespace App\Filament\Support;

use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Carbon;

/**
 * A period-over-period trend for dashboard stats, from real records only.
 *
 * Compares the count in [from, until] with the count in the equally long window just before it,
 * and builds a sparkline of the current period in up to 12 buckets. When there is nothing to
 * compare with, it says so instead of showing a percentage.
 */
final class Trend
{
    /** @param list<float> $series */
    private function __construct(
        public readonly int $current,
        public readonly int $previous,
        public readonly array $series,
        public readonly bool $higherIsBetter,
    ) {}

    /**
     * @param  QueryBuilder  $query  base query (filters applied, no date filter)
     * @param  string  $column  timestamp column the period applies to
     */
    public static function count(QueryBuilder $query, string $column, Carbon $from, Carbon $until, bool $higherIsBetter = true): self
    {
        $length = max(1, (int) ceil($from->diffInDays($until)));
        $prevFrom = $from->copy()->subDays($length);
        $current = (clone $query)->whereBetween($column, [$from, $until])->count();
        $previous = (clone $query)->whereBetween($column, [$prevFrom, $from->copy()->subSecond()])->count();

        // Daily counts for the current period, grouped in the database, then bucketed.
        $daily = (clone $query)->whereBetween($column, [$from, $until])
            ->selectRaw("cast({$column} as date) as d, count(*) as n")->groupByRaw("cast({$column} as date)")
            ->pluck('n', 'd')->all();
        $buckets = min(12, $length);
        $series = array_fill(0, $buckets, 0.0);
        foreach ($daily as $day => $n) {
            $offset = (int) floor($from->copy()->startOfDay()->diffInDays(Carbon::parse((string) $day)));
            $i = min($buckets - 1, max(0, (int) floor($offset * $buckets / $length)));
            $series[$i] += (float) $n;
        }

        return new self($current, $previous, $series, $higherIsBetter);
    }

    public function description(): string
    {
        if ($this->previous === 0) {
            return $this->current === 0 ? 'No activity in this or the previous period' : 'None in the previous period';
        }
        $change = ($this->current - $this->previous) / $this->previous * 100;
        if (abs($change) < 0.05) {
            return 'No change on the previous period';
        }

        return rtrim(rtrim(number_format(abs($change), 1), '0'), '.').'% '.($change > 0 ? 'increase' : 'decrease');
    }

    public function icon(): ?Heroicon
    {
        if ($this->previous === 0 || $this->current === $this->previous) {
            return $this->current > 0 && $this->previous === 0 ? Heroicon::ArrowTrendingUp : null;
        }

        return $this->current > $this->previous ? Heroicon::ArrowTrendingUp : Heroicon::ArrowTrendingDown;
    }

    /** Green when the change is good, red when it's bad, grey when there's nothing to compare. */
    public function color(): string
    {
        if ($this->previous === 0 || $this->current === $this->previous) {
            return 'gray';
        }
        $up = $this->current > $this->previous;

        return $up === $this->higherIsBetter ? 'success' : 'danger';
    }

    /** @return list<float>|null the sparkline, or null when the period is empty (no flat line of zeros) */
    public function chart(): ?array
    {
        return array_sum($this->series) > 0 && count($this->series) > 1 ? $this->series : null;
    }
}

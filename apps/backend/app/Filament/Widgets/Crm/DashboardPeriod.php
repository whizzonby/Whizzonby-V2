<?php

namespace App\Filament\Widgets\Crm;

use Illuminate\Support\Carbon;

/** Resolves the dashboard's period filter into a date range. */
final class DashboardPeriod
{
    /**
     * @param  array<string,mixed>|null  $filters
     * @return array{from:Carbon, until:Carbon, label:string}
     */
    public static function resolve(?array $filters): array
    {
        $period = (string) ($filters['period'] ?? '30');
        if ($period === 'custom' && ! empty($filters['from'])) {
            $from = Carbon::parse((string) $filters['from'])->startOfDay();
            $until = ! empty($filters['until']) ? Carbon::parse((string) $filters['until'])->endOfDay() : now()->endOfDay();

            return ['from' => $from, 'until' => $until, 'label' => $from->format('j M Y').' – '.$until->format('j M Y')];
        }
        $days = in_array($period, ['7', '30', '90', '365'], true) ? (int) $period : 30;

        return ['from' => now()->subDays($days - 1)->startOfDay(), 'until' => now()->endOfDay(),
            'label' => $days === 365 ? 'last 12 months' : "last {$days} days"];
    }
}

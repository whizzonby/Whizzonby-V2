<?php

namespace App\Filament\Marketing;

use App\Filament\Crm\ReportPage;
use App\Modules\Identity\Permission;
use App\Modules\Marketing\Reporting\MarketingReports;

/** Base for the Analytics reports (spec §37): Sprint 5 report layout, analytics permission. */
abstract class AnalyticsReportPage extends ReportPage
{
    protected static string|\UnitEnum|null $navigationGroup = MarketingUi::ANALYTICS;

    public static function canAccess(): bool
    {
        return MarketingUi::can(Permission::AnalyticsView);
    }

    protected function reports(): MarketingReports
    {
        return app(MarketingReports::class);
    }

    /** "Not yet measured" / "Not configured" instead of a misleading zero. */
    protected function measured(int $n): string
    {
        return match ($this->reports()->measurementState()) {
            'measured' => number_format($n),
            'not_measured' => 'Not yet measured',
            default => 'Not configured',
        };
    }

    /** @param array<string,int> $counts @return list<list<scalar>> */
    protected static function rows(array $counts, int $limit = 25): array
    {
        $out = [];
        foreach (array_slice($counts, 0, $limit, true) as $k => $n) {
            $out[] = [$k === '' ? '(none)' : $k, number_format($n)];
        }

        return $out;
    }
}

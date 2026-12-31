<?php

namespace App\Filament\Widgets;

use App\Filament\Support\IndicatorStat;
use App\Filament\Support\Trend;
use App\Modules\Enquiries\EnquiryStatus;
use App\Modules\Enquiries\Models\Enquiry;
use App\Modules\Identity\Permission;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\StatsOverviewWidget;

/** Real enquiry counts only. Spam is excluded and shown separately. */
class EnquiryStatsWidget extends StatsOverviewWidget
{
    protected int|string|array $columnSpan = 'full';

    protected ?string $heading = 'Enquiries';

    public static function canView(): bool
    {
        return (bool) auth()->user()?->can(Permission::EnquiriesView->value);
    }

    protected function getStats(): array
    {
        $counts = Enquiry::query()->selectRaw('status, count(*) as c')->groupBy('status')->pluck('c', 'status');
        $new = (int) ($counts[EnquiryStatus::New->value] ?? 0);
        $trend = Trend::count(Enquiry::query()->where('status', '!=', EnquiryStatus::Spam)->toBase(), 'created_at', now()->subDays(29)->startOfDay(), now()->endOfDay());

        return [
            IndicatorStat::make('New', $new)->icon(Heroicon::OutlinedEnvelope)
                ->description('Awaiting first review')->attention($new > 0),
            IndicatorStat::make('Under review', (int) ($counts[EnquiryStatus::UnderReview->value] ?? 0))->icon(Heroicon::OutlinedEye)
                ->description('Being handled'),
            IndicatorStat::make('Received', $trend->current)->icon(Heroicon::OutlinedInboxArrowDown)->badge('30 days', 'gray')->trend($trend),
        ];
    }
}

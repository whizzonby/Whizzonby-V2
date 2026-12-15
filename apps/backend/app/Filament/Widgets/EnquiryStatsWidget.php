<?php

namespace App\Filament\Widgets;

use App\Modules\Enquiries\EnquiryStatus;
use App\Modules\Enquiries\Models\Enquiry;
use App\Modules\Identity\Permission;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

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
        $last30 = Enquiry::query()->where('status', '!=', EnquiryStatus::Spam)->where('created_at', '>=', now()->subDays(30))->count();

        return [
            Stat::make('New', (int) ($counts[EnquiryStatus::New->value] ?? 0))
                ->description('Awaiting first review')->color('info'),
            Stat::make('Under review', (int) ($counts[EnquiryStatus::UnderReview->value] ?? 0))
                ->description('Being handled')->color('warning'),
            Stat::make('Last 30 days', $last30)
                ->description(((int) ($counts[EnquiryStatus::Spam->value] ?? 0)).' marked as spam in total'),
        ];
    }
}

<?php

namespace App\Filament\Widgets;

use App\Modules\Enquiries\EnquiryCategory;
use App\Modules\Enquiries\EnquiryStatus;
use App\Modules\Enquiries\Models\Enquiry;
use App\Modules\Identity\Permission;
use Filament\Widgets\ChartWidget;

/** Enquiries by category over the last 90 days (excluding spam). */
class EnquiriesByServiceWidget extends ChartWidget
{
    protected ?string $heading = 'Enquiries by type (last 90 days)';

    protected int|string|array $columnSpan = 1;

    protected ?string $maxHeight = '280px';

    public static function canView(): bool
    {
        return (bool) auth()->user()?->can(Permission::EnquiriesView->value);
    }

    protected function getData(): array
    {
        $counts = Enquiry::query()
            ->where('status', '!=', EnquiryStatus::Spam)
            ->where('created_at', '>=', now()->subDays(90))
            ->selectRaw('category, count(*) as c')->groupBy('category')->pluck('c', 'category');

        $cases = array_values(array_filter(EnquiryCategory::cases(), fn ($c) => isset($counts[$c->value])));

        return [
            'datasets' => [[
                'label' => 'Enquiries',
                'data' => array_map(fn ($c) => (int) $counts[$c->value], $cases),
                'backgroundColor' => '#235B80',
                'borderRadius' => 2,
            ]],
            'labels' => array_map(fn ($c) => $c->label(), $cases),
        ];
    }

    protected function getType(): string
    {
        return 'bar';
    }

    protected function getOptions(): array
    {
        return [
            'indexAxis' => 'y',
            'plugins' => ['legend' => ['display' => false]],
            'scales' => ['x' => ['beginAtZero' => true, 'ticks' => ['precision' => 0]]],
        ];
    }
}

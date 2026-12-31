<?php

namespace App\Filament\Pages\Insights;

use App\Filament\Marketing\MarketingUi;
use App\Filament\Resources\Insights\Articles\ArticleResource;
use App\Modules\Identity\Permission;
use App\Modules\Insights\Enums\ArticleStatus;
use App\Modules\Insights\Models\Article;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Carbon;

/**
 * Insights → Editorial calendar (spec §12, §57). A month view of scheduled and published articles,
 * plus the articles in progress with no date. A semantic table, UK dates.
 */
class EditorialCalendar extends Page
{
    protected string $view = 'filament.pages.insights.editorial-calendar';

    protected static string|\UnitEnum|null $navigationGroup = MarketingUi::INSIGHTS;

    protected static ?int $navigationSort = 40;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCalendarDays;

    protected static ?string $slug = 'insights/calendar';

    public string $month = '';

    public static function canAccess(): bool
    {
        return MarketingUi::can(Permission::InsightsView);
    }

    public function mount(): void
    {
        $this->month = now('Europe/London')->format('Y-m');
    }

    public function previous(): void
    {
        $this->month = Carbon::createFromFormat('Y-m', $this->month)->startOfMonth()->subMonth()->format('Y-m');
    }

    public function next(): void
    {
        $this->month = Carbon::createFromFormat('Y-m', $this->month)->startOfMonth()->addMonth()->format('Y-m');
    }

    /** @return array<string,mixed> */
    protected function getViewData(): array
    {
        $tz = 'Europe/London';
        $first = Carbon::createFromFormat('Y-m', $this->month, $tz)->startOfMonth();
        $start = $first->copy()->startOfWeek(Carbon::MONDAY);
        $end = $first->copy()->endOfMonth()->endOfWeek(Carbon::SUNDAY);
        $dated = Article::query()->where(fn ($q) => $q->whereBetween('scheduled_for', [$start->copy()->utc(), $end->copy()->endOfDay()->utc()])
            ->orWhereBetween('published_at', [$start->copy()->utc(), $end->copy()->endOfDay()->utc()]))->get();
        $byDay = [];
        foreach ($dated as $a) {
            $at = ($a->status === ArticleStatus::Scheduled ? $a->scheduled_for : $a->published_at) ?? $a->scheduled_for;
            if ($at !== null) {
                $byDay[$at->copy()->setTimezone($tz)->toDateString()][] = $a;
            }
        }
        $weeks = [];
        for ($day = $start->copy(); $day->lte($end); $day->addWeek()) {
            $weeks[] = array_map(fn ($i) => $day->copy()->addDays($i), range(0, 6));
        }

        return [
            'title' => $first->format('F Y'),
            'weeks' => $weeks,
            'byDay' => $byDay,
            'monthNumber' => $first->month,
            'today' => now($tz)->toDateString(),
            'undated' => Article::query()->whereIn('status', [ArticleStatus::Draft, ArticleStatus::InReview, ArticleStatus::Returned, ArticleStatus::Approved])
                ->whereNull('scheduled_for')->orderBy('status')->orderBy('title')->get(),
            'editUrl' => fn (Article $a) => ArticleResource::getUrl('edit', ['record' => $a]),
        ];
    }
}

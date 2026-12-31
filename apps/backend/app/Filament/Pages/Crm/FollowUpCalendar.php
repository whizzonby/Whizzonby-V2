<?php

namespace App\Filament\Pages\Crm;

use App\Filament\Crm\CrmUi;
use App\Filament\Resources\Crm\Tasks\TaskResource;
use App\Modules\BusinessDevelopment\Models\CrmTask;
use App\Modules\Identity\Permission;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Carbon;

/**
 * Business Development → Follow-up calendar (spec §18). A month view of open tasks the user may
 * see (their own, or the team's with crm.tasks.view_all). Built as a real table with headers so
 * it reads correctly with a screen reader. Days are UK dates; each task shows its own timezone.
 */
class FollowUpCalendar extends Page
{
    protected string $view = 'filament.pages.crm.follow-up-calendar';

    protected static string|\UnitEnum|null $navigationGroup = CrmUi::BD;

    protected static ?int $navigationSort = 71;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCalendarDays;

    protected static ?string $navigationLabel = 'Follow-up calendar';

    protected static ?string $slug = 'business-development/calendar';

    public string $month = '';

    public bool $mineOnly = true;

    public static function canAccess(): bool
    {
        return TaskResource::canViewAny();
    }

    public function mount(): void
    {
        $this->month = now('Europe/London')->format('Y-m');
        $this->mineOnly = ! CrmUi::can(Permission::CrmTasksViewAll);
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
        $user = CrmUi::user();
        $tasks = CrmTask::query()->open()->whereBetween('due_at', [$start->copy()->utc(), $end->copy()->endOfDay()->utc()])
            ->when($this->mineOnly || ! $user->canDo(Permission::CrmTasksViewAll), fn ($q) => $q->where('assigned_to', $user->id))
            ->with('assignee')->orderBy('due_at')->get()
            ->groupBy(fn (CrmTask $t) => $t->due_at->copy()->setTimezone($tz)->toDateString());

        $weeks = [];
        for ($day = $start->copy(); $day->lte($end); $day->addWeek()) {
            $weeks[] = array_map(fn ($i) => $day->copy()->addDays($i), range(0, 6));
        }

        return [
            'title' => $first->format('F Y'),
            'weeks' => $weeks,
            'tasks' => $tasks,
            'monthNumber' => $first->month,
            'today' => now($tz)->toDateString(),
            'canSeeAll' => $user->canDo(Permission::CrmTasksViewAll),
            'editUrl' => fn (CrmTask $t) => TaskResource::getUrl('edit', ['record' => $t]),
        ];
    }
}

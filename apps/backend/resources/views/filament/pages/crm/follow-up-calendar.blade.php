{{-- Follow-up calendar (Sprint 5 §18): a semantic table; overdue items are labelled in text, not only colour. --}}
<x-filament-panels::page>
    <div style="display:flex; flex-wrap:wrap; gap:0.75rem; align-items:center; justify-content:space-between">
        <div style="display:flex; gap:0.5rem; align-items:center">
            <x-filament::button wire:click="previous" color="gray" size="sm" icon="heroicon-o-chevron-left">Previous month</x-filament::button>
            <h2 style="font-size:1.1rem; font-weight:600; margin:0 0.5rem" aria-live="polite">{{ $title }}</h2>
            <x-filament::button wire:click="next" color="gray" size="sm" icon="heroicon-o-chevron-right" icon-position="after">Next month</x-filament::button>
        </div>
        @if ($canSeeAll)
            <label style="display:flex; gap:0.5rem; align-items:center; font-size:0.875rem">
                <input type="checkbox" wire:model.live="mineOnly"> Only my tasks
            </label>
        @endif
    </div>

    <div style="overflow-x:auto">
        <table style="width:100%; border-collapse:collapse; table-layout:fixed; min-width:56rem; font-size:0.8rem">
            <caption style="text-align:left; color:var(--gray-500); padding-bottom:0.5rem">Open follow-ups due in {{ $title }} (UK dates; each task shows its own timezone)</caption>
            <thead>
                <tr>
                    @foreach (['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'] as $d)
                        <th scope="col" style="text-align:left; padding:0.4rem; border-bottom:1px solid var(--gray-200); font-weight:600">{{ $d }}</th>
                    @endforeach
                </tr>
            </thead>
            <tbody>
                @foreach ($weeks as $week)
                    <tr>
                        @foreach ($week as $day)
                            @php $key = $day->toDateString(); $items = $tasks->get($key, collect()); @endphp
                            <td style="vertical-align:top; height:6.5rem; padding:0.35rem; border:1px solid var(--gray-100); {{ $day->month !== $monthNumber ? 'background:var(--gray-50); color:var(--gray-400);' : '' }}">
                                <div style="font-weight:600; {{ $key === $today ? 'text-decoration:underline;' : '' }}">
                                    {{ $day->format('j') }}@if ($key === $today)<span style="position:absolute; width:1px; height:1px; overflow:hidden; clip:rect(0 0 0 0)"> (today)</span>@endif
                                </div>
                                @foreach ($items as $task)
                                    <a href="{{ $editUrl($task) }}" style="display:block; margin-top:0.25rem; padding:0.2rem 0.3rem; border-left:3px solid {{ $task->isOverdue() ? 'var(--danger-600)' : 'var(--primary-600)' }}; background:white; border-radius:0.25rem; text-decoration:none; color:inherit">
                                        <span style="font-weight:500">{{ $task->due_at->copy()->setTimezone($task->due_timezone)->format('H:i') }}</span>
                                        {{ \Illuminate\Support\Str::limit($task->title, 40) }}
                                        @if ($task->isOverdue())<strong style="color:var(--danger-700)"> · Overdue</strong>@endif
                                        @if ($task->assignee && ! $this->mineOnly)<span style="color:var(--gray-500)"> · {{ $task->assignee->name }}</span>@endif
                                    </a>
                                @endforeach
                            </td>
                        @endforeach
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</x-filament-panels::page>

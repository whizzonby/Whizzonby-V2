{{-- Editorial calendar (Sprint 6): a semantic month table; status in text, not colour alone. --}}
<x-filament-panels::page>
    <div style="display:flex; gap:0.5rem; align-items:center">
        <x-filament::button wire:click="previous" color="gray" size="sm" icon="heroicon-o-chevron-left">Previous month</x-filament::button>
        <h2 style="font-size:1.1rem; font-weight:600; margin:0 0.5rem" aria-live="polite">{{ $title }}</h2>
        <x-filament::button wire:click="next" color="gray" size="sm" icon="heroicon-o-chevron-right" icon-position="after">Next month</x-filament::button>
    </div>

    <div style="overflow-x:auto">
        <table style="width:100%; border-collapse:collapse; table-layout:fixed; min-width:56rem; font-size:0.8rem">
            <caption style="text-align:left; color:var(--gray-500); padding-bottom:0.5rem">Scheduled and published articles in {{ $title }} (UK dates)</caption>
            <thead><tr>
                @foreach (['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'] as $d)
                    <th scope="col" style="text-align:left; padding:0.4rem; border-bottom:1px solid var(--gray-200)">{{ $d }}</th>
                @endforeach
            </tr></thead>
            <tbody>
                @foreach ($weeks as $week)
                    <tr>
                        @foreach ($week as $day)
                            @php $key = $day->toDateString(); @endphp
                            <td style="vertical-align:top; height:6rem; padding:0.35rem; border:1px solid var(--gray-100); {{ $day->month !== $monthNumber ? 'background:var(--gray-50); color:var(--gray-400);' : '' }}">
                                <div style="font-weight:600; {{ $key === $today ? 'text-decoration:underline;' : '' }}">{{ $day->format('j') }}</div>
                                @foreach ($byDay[$key] ?? [] as $a)
                                    <a href="{{ $editUrl($a) }}" style="display:block; margin-top:0.25rem; padding:0.2rem 0.3rem; border-left:3px solid {{ $a->status->value === 'scheduled' ? 'var(--warning-600)' : 'var(--success-600)' }}; background:white; text-decoration:none; color:inherit">
                                        <strong>{{ $a->status->value === 'scheduled' ? 'Scheduled' : 'Published' }}:</strong> {{ \Illuminate\Support\Str::limit($a->title, 50) }}
                                    </a>
                                @endforeach
                            </td>
                        @endforeach
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    <x-filament::section heading="In progress (no date yet)">
        @forelse ($undated as $a)
            <p style="margin:0.25rem 0; font-size:0.875rem"><a href="{{ $editUrl($a) }}" style="text-decoration:underline">{{ $a->title }}</a> <span style="color:var(--gray-500)">· {{ $a->status->label() }}</span></p>
        @empty
            <p style="margin:0; color:var(--gray-500); font-size:0.875rem">Nothing in progress.</p>
        @endforelse
    </x-filament::section>
</x-filament-panels::page>

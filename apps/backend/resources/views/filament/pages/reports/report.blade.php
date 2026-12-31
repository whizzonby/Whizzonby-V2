{{-- Business development report (Sprint 5 §32). Real records only; every value escaped. --}}
<x-filament-panels::page>
    <form wire:submit.prevent style="display:flex; flex-wrap:wrap; gap:1rem; align-items:flex-end">
        @if ($usesPeriod)
            <label style="display:flex; flex-direction:column; gap:0.25rem; font-size:0.875rem"><span style="font-weight:500">From</span>
                <input type="date" wire:model.live="from" style="padding:0.4rem 0.6rem; border:1px solid var(--gray-300); border-radius:0.5rem"></label>
            <label style="display:flex; flex-direction:column; gap:0.25rem; font-size:0.875rem"><span style="font-weight:500">Until</span>
                <input type="date" wire:model.live="until" style="padding:0.4rem 0.6rem; border:1px solid var(--gray-300); border-radius:0.5rem"></label>
        @endif
        <label style="display:flex; flex-direction:column; gap:0.25rem; font-size:0.875rem"><span style="font-weight:500">Staff</span>
            <select wire:model.live="staff" style="min-width:12rem; padding:0.4rem 0.6rem; border:1px solid var(--gray-300); border-radius:0.5rem">
                <option value="">Everyone</option>
                @foreach ($users as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach
            </select></label>
    </form>

    @foreach ($sections as $section)
        <x-filament::section :heading="$section['title']">
            <div style="overflow-x:auto">
                <table style="width:100%; border-collapse:collapse; font-size:0.875rem">
                    <caption style="position:absolute; width:1px; height:1px; overflow:hidden; clip:rect(0 0 0 0)">{{ $section['title'] }}</caption>
                    <thead><tr style="border-bottom:1px solid var(--gray-200)">
                        @foreach ($section['headers'] as $i => $h)
                            <th scope="col" style="text-align:{{ $i === 0 ? 'left' : 'right' }}; padding:0.5rem 0.75rem; font-weight:600">{{ $h }}</th>
                        @endforeach
                    </tr></thead>
                    <tbody>
                        @forelse ($section['rows'] as $row)
                            <tr style="border-bottom:1px solid var(--gray-100)">
                                @foreach ($row as $i => $cell)
                                    @if ($i === 0)<th scope="row" style="text-align:left; padding:0.5rem 0.75rem; font-weight:500">{{ $cell }}</th>
                                    @else<td style="text-align:right; padding:0.5rem 0.75rem; white-space:nowrap">{{ $cell ?? '—' }}</td>@endif
                                @endforeach
                            </tr>
                        @empty
                            <tr><td colspan="{{ count($section['headers']) }}" style="padding:0.75rem; color:var(--gray-500)">No records for this selection.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if (! empty($section['note']))<p style="margin-top:0.5rem; font-size:0.8rem; color:var(--gray-500)">{{ $section['note'] }}</p>@endif
        </x-filament::section>
    @endforeach

    <x-filament::section heading="How these figures are calculated" collapsible collapsed>
        <ul style="list-style:disc; padding-left:1.25rem; font-size:0.85rem; display:flex; flex-direction:column; gap:0.35rem">
            @foreach ($definitions as $d)<li>{{ $d }}</li>@endforeach
        </ul>
    </x-filament::section>
</x-filament-panels::page>

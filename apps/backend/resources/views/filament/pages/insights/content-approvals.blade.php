{{-- Content approvals: a queue per content type. --}}
<x-filament-panels::page>
    @foreach ($groups as [$heading, $visible, $items])
        @if ($visible)
            <x-filament::section :heading="$heading . ' (' . $items->count() . ')'">
                @forelse ($items as $i)
                    <div style="display:flex; justify-content:space-between; gap:1rem; padding:0.5rem 0; border-top:1px solid var(--gray-100); font-size:0.875rem">
                        <div><a href="{{ $i['url'] }}" style="font-weight:600; text-decoration:underline">{{ $i['title'] }}</a>
                            <div style="color:var(--gray-500)">{{ $i['meta'] }}</div></div>
                        <div style="color:var(--gray-500); white-space:nowrap">waiting {{ $i['since']?->diffForHumans(syntax: \Carbon\CarbonInterface::DIFF_ABSOLUTE) }}</div>
                    </div>
                @empty
                    <p style="margin:0; color:var(--gray-500); font-size:0.875rem">Nothing waiting.</p>
                @endforelse
            </x-filament::section>
        @endif
    @endforeach
</x-filament-panels::page>

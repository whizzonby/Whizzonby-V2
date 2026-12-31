{{-- Marketing overview (Sprint 6 §36). Real figures only; states are labelled in text. --}}
<x-filament-panels::page>
    <form wire:submit.prevent style="display:flex; flex-wrap:wrap; gap:1rem; align-items:flex-end">
        <label style="display:flex; flex-direction:column; gap:0.25rem; font-size:0.875rem"><span style="font-weight:500">Period</span>
            <select wire:model.live="period" style="min-width:12rem; padding:0.4rem 0.6rem; border:1px solid var(--gray-300); border-radius:0.5rem">
                <option value="7">Last 7 days</option><option value="30">Last 30 days</option><option value="90">Last 90 days</option><option value="365">Last 12 months</option>
            </select></label>
        <label style="display:flex; flex-direction:column; gap:0.25rem; font-size:0.875rem"><span style="font-weight:500">Channel (enquiries)</span>
            <select wire:model.live="channel" style="min-width:12rem; padding:0.4rem 0.6rem; border:1px solid var(--gray-300); border-radius:0.5rem">
                <option value="">All channels</option>
                @foreach ($channelOptions as $v => $l)<option value="{{ $v }}">{{ $l }}</option>@endforeach
            </select></label>
    </form>

    @if ($state !== 'measured')
        <x-filament::section>
            <p style="margin:0; font-size:0.9rem">
                @if ($state === 'not_configured')
                    <strong>Website analytics is not configured</strong> (ANALYTICS_ENABLED is off). Visit and engagement figures are shown as "Not configured", never as zero.
                @else
                    <strong>No website visits have been measured yet.</strong> Page views are recorded only for visitors who accept analytics cookies, so figures appear after launch. Enquiry and CRM figures below are real.
                @endif
            </p>
        </x-filament::section>
    @endif

    <div style="display:grid; grid-template-columns:repeat(auto-fill, minmax(15rem, 1fr)); gap:1rem">
        @foreach ($cards as [$title, $value, $note])
            <x-filament::section>
                <p style="margin:0; font-size:0.8rem; color:var(--gray-500)">{{ $title }} <span style="position:absolute; width:1px; height:1px; overflow:hidden; clip:rect(0 0 0 0)">({{ $label }})</span></p>
                <p style="margin:0.35rem 0; font-size:1.45rem; font-weight:600">{{ $value }}</p>
                <p style="margin:0; font-size:0.78rem; color:var(--gray-500)">{{ $note }}</p>
            </x-filament::section>
        @endforeach
    </div>

    <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(22rem, 1fr)); gap:1rem">
        <x-filament::section heading="Most viewed pages" :description="'Page views, ' . $label">
            @if ($topPages === [])
                <p style="margin:0; color:var(--gray-500); font-size:0.875rem">{{ $state === 'measured' ? 'No page views in this period.' : 'Not yet measured.' }}</p>
            @else
                <table style="width:100%; border-collapse:collapse; font-size:0.875rem">
                    <caption style="position:absolute; width:1px; height:1px; overflow:hidden; clip:rect(0 0 0 0)">Most viewed pages</caption>
                    <thead><tr><th scope="col" style="text-align:left; padding:0.35rem 0">Page</th><th scope="col" style="text-align:right">Views</th></tr></thead>
                    <tbody>@foreach ($topPages as $path => $n)<tr style="border-top:1px solid var(--gray-100)"><th scope="row" style="text-align:left; font-weight:400; padding:0.35rem 0; font-family:monospace">{{ $path ?: '/' }}</th><td style="text-align:right">{{ number_format($n) }}</td></tr>@endforeach</tbody>
                </table>
            @endif
        </x-filament::section>
        <x-filament::section heading="Enquiries by channel" :description="'Non-spam enquiries, ' . $label . '. Unknown means no attribution was recorded.'">
            @if ($channels === [])
                <p style="margin:0; color:var(--gray-500); font-size:0.875rem">No enquiries in this period.</p>
            @else
                <table style="width:100%; border-collapse:collapse; font-size:0.875rem">
                    <caption style="position:absolute; width:1px; height:1px; overflow:hidden; clip:rect(0 0 0 0)">Enquiries by channel</caption>
                    <thead><tr><th scope="col" style="text-align:left; padding:0.35rem 0">Channel</th><th scope="col" style="text-align:right">Enquiries</th></tr></thead>
                    <tbody>@foreach ($channels as $c => $n)<tr style="border-top:1px solid var(--gray-100)"><th scope="row" style="text-align:left; font-weight:400; padding:0.35rem 0">{{ \App\Modules\Marketing\Enums\Channel::tryFrom($c)?->label() ?? 'Unknown' }}</th><td style="text-align:right">{{ number_format($n) }}</td></tr>@endforeach</tbody>
                </table>
            @endif
        </x-filament::section>
    </div>
</x-filament-panels::page>

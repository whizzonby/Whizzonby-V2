{{-- Sitemap (Sprint 6 §43). --}}
<x-filament-panels::page>
    <x-filament::section :heading="'Listed in sitemap.xml (' . count($entries) . ')'" description="Published, indexable pages only. Drafts, previews, secure links, subscription pages and admin are never listed.">
        <div style="overflow-x:auto">
            <table style="width:100%; border-collapse:collapse; font-size:0.85rem">
                <caption style="position:absolute; width:1px; height:1px; overflow:hidden; clip:rect(0 0 0 0)">Sitemap entries</caption>
                <thead><tr><th scope="col" style="text-align:left; padding:0.35rem 0">Address</th><th scope="col" style="text-align:left; padding:0.35rem 0">Last changed</th></tr></thead>
                <tbody>
                    @forelse ($entries as $e)
                        <tr style="border-top:1px solid var(--gray-100)">
                            <td style="padding:0.35rem 0; font-family:monospace"><a href="{{ $frontend . $e['path'] }}" target="_blank" rel="noopener" style="text-decoration:underline">{{ $e['path'] }}</a></td>
                            <td style="padding:0.35rem 0">{{ isset($e['updated_at']) && $e['updated_at'] ? \Illuminate\Support\Carbon::parse($e['updated_at'])->format('j M Y') : '—' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="2" style="padding:0.5rem 0; color:var(--gray-500)">No pages listed.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </x-filament::section>

    <x-filament::section :heading="'Published but left out (' . count($excluded) . ')'">
        @forelse ($excluded as $r)
            <p style="margin:0.25rem 0; font-size:0.875rem"><span style="font-family:monospace">{{ $r['path'] }}</span> · {{ $r['label'] }} · <span style="color:var(--gray-500)">{{ $r['indexable'] ? 'excluded from sitemap' : 'not indexed (noindex)' }}</span></p>
        @empty
            <p style="margin:0; color:var(--gray-500); font-size:0.875rem">Every published page is listed.</p>
        @endforelse
    </x-filament::section>
</x-filament-panels::page>

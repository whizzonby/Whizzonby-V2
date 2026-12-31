{{-- Page metadata (Sprint 6 §40). --}}
<x-filament-panels::page>
    <label style="display:flex; flex-direction:column; gap:0.25rem; font-size:0.875rem; max-width:24rem"><span style="font-weight:500">Search pages</span>
        <input type="search" wire:model.live.debounce.300ms="search" style="padding:0.45rem 0.6rem; border:1px solid var(--gray-300); border-radius:0.5rem"></label>

    <div style="overflow-x:auto">
        <table style="width:100%; border-collapse:collapse; font-size:0.85rem; min-width:56rem">
            <caption style="text-align:left; color:var(--gray-500); padding-bottom:0.5rem">{{ count($records) }} published pages. Effective values: empty fields fall back to the page title and summary.</caption>
            <thead><tr>
                @foreach (['Page', 'Search title', 'Description', 'Indexing', 'Sharing image', ''] as $h)
                    <th scope="col" style="text-align:left; padding:0.4rem 0.5rem 0.4rem 0; border-bottom:1px solid var(--gray-200)">{{ $h }}</th>
                @endforeach
            </tr></thead>
            <tbody>
                @forelse ($records as $r)
                    <tr style="border-top:1px solid var(--gray-100); vertical-align:top">
                        <th scope="row" style="text-align:left; font-weight:500; padding:0.45rem 0.5rem 0.45rem 0">{{ $r['label'] }}
                            <div style="font-weight:400; color:var(--gray-500)">{{ $r['type'] }} · <a href="{{ $frontend . $r['path'] }}" target="_blank" rel="noopener" style="font-family:monospace; text-decoration:underline">{{ $r['path'] }}</a></div></th>
                        <td style="padding:0.45rem 0.5rem 0.45rem 0">{{ $r['title'] }} <span style="color:var(--gray-500)">({{ mb_strlen($r['title']) }})</span></td>
                        <td style="padding:0.45rem 0.5rem 0.45rem 0">{{ $r['description'] !== '' ? \Illuminate\Support\Str::limit($r['description'], 110) : 'Missing' }}</td>
                        <td style="padding:0.45rem 0.5rem 0.45rem 0">{{ $r['indexable'] ? 'Indexed' : 'Not indexed' }}{{ $r['in_sitemap'] ? '' : ' · not in sitemap' }}</td>
                        <td style="padding:0.45rem 0.5rem 0.45rem 0">{{ $r['og_image'] ? 'Own image' : 'Default' }}</td>
                        <td style="padding:0.45rem 0">
                            @if ($r['key'])
                                {{ ($this->editMetadataAction)(['key' => $r['key'], 'id' => $r['id']]) }}
                            @else
                                <span style="color:var(--gray-500)">Edit in its form</span>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" style="padding:0.75rem 0; color:var(--gray-500)">No published pages match.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <x-filament-actions::modals />
</x-filament-panels::page>

{{-- Social images (Sprint 6 §45). --}}
<x-filament-panels::page>
    <table style="width:100%; border-collapse:collapse; font-size:0.875rem">
        <caption style="text-align:left; color:var(--gray-500); padding-bottom:0.5rem">Default sharing image per page type. A page's own image always wins.</caption>
        <thead><tr><th scope="col" style="text-align:left; padding:0.4rem 0">Page type</th><th scope="col" style="text-align:left">Image</th><th scope="col"><span style="position:absolute; width:1px; height:1px; overflow:hidden; clip:rect(0 0 0 0)">Action</span></th></tr></thead>
        <tbody>
            @foreach ($types as $type => $label)
                @php $media = $set->get($type)?->media; @endphp
                <tr style="border-top:1px solid var(--gray-100)">
                    <th scope="row" style="text-align:left; font-weight:500; padding:0.5rem 0">{{ $label }}</th>
                    <td>{{ $media ? ($media->alt_text ?: $media->original_filename) : 'Generated template' }}</td>
                    <td style="text-align:right">{{ ($this->chooseAction)(['type' => $type]) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
    <x-filament-actions::modals />
</x-filament-panels::page>

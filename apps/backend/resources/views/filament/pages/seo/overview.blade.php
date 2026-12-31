{{-- SEO overview (Sprint 6 §40–§41). Severity is written in text, not colour alone. --}}
<x-filament-panels::page>
    <div style="display:grid; grid-template-columns:repeat(auto-fill, minmax(13rem, 1fr)); gap:1rem">
        @foreach ($cards as [$title, $value])
            <x-filament::section>
                <p style="margin:0; font-size:0.8rem; color:var(--gray-500)">{{ $title }}</p>
                <p style="margin:0.35rem 0 0; font-size:1.35rem; font-weight:600">{{ $value }}</p>
            </x-filament::section>
        @endforeach
    </div>

    <x-filament::section heading="Technical checks" description="Checked now against published content. Search rankings and impressions are not shown: they will come from Google Search Console once the site is live and verified.">
        @if ($issues === [])
            <p style="margin:0; font-size:0.875rem">No issues found.</p>
        @else
            <div style="overflow-x:auto">
                <table style="width:100%; border-collapse:collapse; font-size:0.875rem">
                    <caption style="position:absolute; width:1px; height:1px; overflow:hidden; clip:rect(0 0 0 0)">SEO issues</caption>
                    <thead><tr>
                        <th scope="col" style="text-align:left; padding:0.4rem 0.5rem 0.4rem 0">Severity</th>
                        <th scope="col" style="text-align:left; padding:0.4rem 0.5rem">Check</th>
                        <th scope="col" style="text-align:left; padding:0.4rem 0.5rem">Detail</th>
                        <th scope="col" style="text-align:left; padding:0.4rem 0.5rem">Page</th>
                    </tr></thead>
                    <tbody>
                        @foreach ($issues as $i)
                            <tr style="border-top:1px solid var(--gray-100)">
                                <td style="padding:0.4rem 0.5rem 0.4rem 0; font-weight:600; color:{{ ['error' => 'var(--danger-700)', 'warning' => 'var(--warning-700)', 'info' => 'var(--gray-600)'][$i['severity']] }}">{{ ucfirst($i['severity']) }}</td>
                                <td style="padding:0.4rem 0.5rem">{{ $i['type'] }}</td>
                                <td style="padding:0.4rem 0.5rem">{{ $i['message'] }}</td>
                                <td style="padding:0.4rem 0.5rem; font-family:monospace">
                                    @if ($i['url'])<a href="{{ $frontend . $i['url'] }}" target="_blank" rel="noopener" style="text-decoration:underline">{{ $i['url'] }}</a>@else — @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-filament::section>
</x-filament-panels::page>

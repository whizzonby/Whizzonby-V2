{{-- Commercial values by meaning and currency (Sprint 5 §7, §31). Every value is escaped. --}}
<x-filament-widgets::widget>
    <x-filament::section heading="Commercial values" description="Each currency is shown separately; currencies are never added together or converted.">
        <div style="overflow-x:auto">
            <table style="width:100%; border-collapse:collapse; font-size:0.875rem">
                <caption style="text-align:left; padding-bottom:0.5rem; color:var(--gray-500)">Values by meaning and currency</caption>
                <thead>
                    <tr style="border-bottom:1px solid var(--gray-200)">
                        <th scope="col" style="text-align:left; padding:0.5rem 0.75rem 0.5rem 0; font-weight:600">Measure</th>
                        <th scope="col" style="text-align:right; padding:0.5rem 0; font-weight:600">Value</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($rows as $row)
                        <tr style="border-bottom:1px solid var(--gray-100)">
                            <th scope="row" style="text-align:left; padding:0.75rem 0.75rem 0.75rem 0; font-weight:500; vertical-align:top">
                                {{ $row['label'] }}
                                <div style="font-weight:400; color:var(--gray-500); font-size:0.8rem">{{ $row['note'] }}</div>
                            </th>
                            <td style="text-align:right; padding:0.75rem 0; vertical-align:top; white-space:nowrap">
                                @forelse ($row['values'] as $currency => $amount)
                                    <div>{{ $format($amount, $currency) }}</div>
                                @empty
                                    <span style="color:var(--gray-500)">None recorded</span>
                                @endforelse
                            </td>
                        </tr>
                    @endforeach
                    <tr>
                        <th scope="row" style="text-align:left; padding:0.75rem 0.75rem 0.75rem 0; font-weight:500">
                            Invoiced revenue and cash received
                            <div style="font-weight:400; color:var(--gray-500); font-size:0.8rem">This platform has no invoicing or accounting data, so these are not shown.</div>
                        </th>
                        <td style="text-align:right; padding:0.75rem 0; color:var(--gray-500)">Not tracked here</td>
                    </tr>
                </tbody>
            </table>
        </div>
        <p style="margin-top:0.75rem; color:var(--gray-500); font-size:0.8rem">
            {{ $counts['open'] }} open {{ \Illuminate\Support\Str::plural('opportunity', $counts['open']) }}:
            {{ $counts['without_value'] }} without an estimate (not counted as zero),
            {{ $counts['without_probability'] }} without a probability (not weighted).
        </p>
    </x-filament::section>
</x-filament-widgets::widget>

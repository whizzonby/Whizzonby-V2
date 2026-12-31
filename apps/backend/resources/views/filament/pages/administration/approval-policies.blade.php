{{-- Approval policies (Sprint 5 §3.6). --}}
<x-filament-panels::page>
    <form wire:submit="save">
        <x-filament::section description="Four-eyes: the author may not approve their own work. Separate publication: the approver may not also publish or record the submission. While a policy is off, self-approval is allowed but recorded in the approval history.">
            <table style="width:100%; border-collapse:collapse; font-size:0.9rem">
                <caption style="position:absolute; width:1px; height:1px; overflow:hidden; clip:rect(0 0 0 0)">Approval separation by record type</caption>
                <thead><tr style="border-bottom:1px solid var(--gray-200)">
                    <th scope="col" style="text-align:left; padding:0.5rem 0">Records</th>
                    <th scope="col" style="text-align:center; padding:0.5rem">Four-eyes approval</th>
                    <th scope="col" style="text-align:center; padding:0.5rem">Separate publication</th>
                </tr></thead>
                <tbody>
                    @foreach ($domains as $d)
                        <tr style="border-bottom:1px solid var(--gray-100)">
                            <th scope="row" style="text-align:left; padding:0.6rem 0; font-weight:500">{{ $d->label() }}
                                <div style="font-weight:400; color:var(--gray-500); font-size:0.8rem">Author: {{ $d->authorDescription() }}.</div></th>
                            <td style="text-align:center"><input type="checkbox" id="fe-{{ $d->value }}" wire:model="policies.{{ $d->value }}.four_eyes">
                                <label for="fe-{{ $d->value }}" style="position:absolute; width:1px; height:1px; overflow:hidden; clip:rect(0 0 0 0)">Four-eyes approval for {{ $d->label() }}</label></td>
                            <td style="text-align:center"><input type="checkbox" id="sp-{{ $d->value }}" wire:model="policies.{{ $d->value }}.separate_publisher">
                                <label for="sp-{{ $d->value }}" style="position:absolute; width:1px; height:1px; overflow:hidden; clip:rect(0 0 0 0)">Separate publication for {{ $d->label() }}</label></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            <p style="margin-top:0.75rem; font-size:0.8rem; color:var(--gray-500)">Turning four-eyes on requires at least two people with approval permissions, or approvals will be blocked.</p>
        </x-filament::section>
        <div style="margin-top:1rem"><x-filament::button type="submit">Save policies</x-filament::button></div>
    </form>
</x-filament-panels::page>

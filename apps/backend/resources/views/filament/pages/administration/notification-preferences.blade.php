{{-- My notifications (Sprint 5 §34). Labels are associated with each checkbox. --}}
<x-filament-panels::page>
    <form wire:submit="save">
        <x-filament::section description="Notifications appear in the bell at the top of the admin panel. Email copies go only to your own address and contain a link, not the record's contents.">
            <table style="width:100%; border-collapse:collapse; font-size:0.9rem">
                <caption style="position:absolute; width:1px; height:1px; overflow:hidden; clip:rect(0 0 0 0)">Notification preferences</caption>
                <thead><tr style="border-bottom:1px solid var(--gray-200)">
                    <th scope="col" style="text-align:left; padding:0.5rem 0">Notification</th>
                    <th scope="col" style="text-align:center; padding:0.5rem">In the admin panel</th>
                    <th scope="col" style="text-align:center; padding:0.5rem">Email to me</th>
                </tr></thead>
                <tbody>
                    @foreach ($types as $type)
                        <tr style="border-bottom:1px solid var(--gray-100)">
                            <th scope="row" style="text-align:left; padding:0.6rem 0; font-weight:500">{{ $type->label() }}</th>
                            <td style="text-align:center"><input type="checkbox" id="inapp-{{ $type->value }}" wire:model="prefs.{{ $type->value }}.in_app">
                                <label for="inapp-{{ $type->value }}" style="position:absolute; width:1px; height:1px; overflow:hidden; clip:rect(0 0 0 0)">{{ $type->label() }} in the admin panel</label></td>
                            <td style="text-align:center"><input type="checkbox" id="email-{{ $type->value }}" wire:model="prefs.{{ $type->value }}.email">
                                <label for="email-{{ $type->value }}" style="position:absolute; width:1px; height:1px; overflow:hidden; clip:rect(0 0 0 0)">{{ $type->label() }} by email</label></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </x-filament::section>
        <div style="margin-top:1rem"><x-filament::button type="submit">Save preferences</x-filament::button></div>
    </form>
</x-filament-panels::page>

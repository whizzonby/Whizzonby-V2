{{-- Accessible Kanban (Sprint 5 §14, §42): no drag and drop needed; every move is a labelled control. --}}
<x-filament-panels::page>
    <style>
        .kb-board { display: flex; gap: 1rem; overflow-x: auto; padding-bottom: 0.5rem; }
        .kb-col { flex: 0 0 17rem; }
        @media (max-width: 640px) { .kb-board { flex-direction: column; overflow-x: visible; } .kb-col { flex: 1 1 auto; } }
    </style>
    <div role="status" aria-live="polite" style="position:absolute; width:1px; height:1px; overflow:hidden; clip:rect(0 0 0 0)">{{ $announcement }}</div>

    <form wire:submit.prevent style="display:flex; flex-wrap:wrap; gap:1rem; align-items:flex-end">
        <label style="display:flex; flex-direction:column; gap:0.25rem; font-size:0.875rem">
            <span style="font-weight:500">Staff</span>
            <select wire:model.live="assignedTo" style="min-width:12rem; padding:0.4rem 0.6rem; border:1px solid var(--gray-300); border-radius:0.5rem">
                <option value="">Everyone</option>
                @foreach ($users as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach
            </select>
        </label>
        <label style="display:flex; flex-direction:column; gap:0.25rem; font-size:0.875rem">
            <span style="font-weight:500">Service</span>
            <select wire:model.live="serviceId" style="min-width:12rem; padding:0.4rem 0.6rem; border:1px solid var(--gray-300); border-radius:0.5rem">
                <option value="">All services</option>
                @foreach ($services as $id => $title)<option value="{{ $id }}">{{ $title }}</option>@endforeach
            </select>
        </label>
        <p style="font-size:0.8rem; color:var(--gray-500); margin:0">Closed opportunities are not shown. Close an opportunity from its page (a reason or evidence is required).</p>
    </form>

    <div class="kb-board" role="list" aria-label="Pipeline stages">
        @foreach ($columns as $column)
            <section role="listitem" class="kb-col" aria-labelledby="stage-{{ $column['stage']->value }}"
                style="background:var(--gray-50); border:1px solid var(--gray-200); border-radius:0.75rem; padding:0.75rem; display:flex; flex-direction:column; gap:0.6rem">
                <header>
                    <h2 id="stage-{{ $column['stage']->value }}" style="font-weight:600; font-size:0.95rem; margin:0">
                        {{ $column['stage']->label() }} <span style="color:var(--gray-500); font-weight:400">({{ $column['count'] }})</span>
                    </h2>
                    @if ($canSeeMoney && ! empty($column['totals']))
                        <p style="font-size:0.75rem; color:var(--gray-500); margin:0.2rem 0 0">
                            @foreach ($column['totals'] as $cur => $sum){{ $money($sum, $cur) }}@if (! $loop->last) · @endif @endforeach
                        </p>
                    @endif
                </header>
                @forelse ($column['cards'] as $card)
                    <article aria-labelledby="card-{{ $card->id }}" style="background:white; border:1px solid var(--gray-200); border-radius:0.6rem; padding:0.6rem 0.7rem; font-size:0.85rem">
                        <h3 id="card-{{ $card->id }}" style="margin:0; font-weight:600; font-size:0.875rem">
                            <a href="{{ $viewUrl($card) }}" style="text-decoration:underline; text-underline-offset:2px">{{ $card->reference }} · {{ $card->title }}</a>
                        </h3>
                        <p style="margin:0.25rem 0 0; color:var(--gray-600)">{{ $card->organisation?->name ?? 'No organisation' }}</p>
                        <p style="margin:0.25rem 0 0; color:var(--gray-500); font-size:0.78rem">
                            @if ($canSeeMoney)
                                {{ $card->estimated_value !== null ? $money($card->estimated_value, $card->currency) : 'No estimate' }}@if ($card->probability !== null) · {{ $card->probability }}% (assumed)@endif ·
                            @endif
                            {{ $card->expected_close_on ? 'Close '.$card->expected_close_on->format('j M Y') : 'No close date' }}
                            @if ($card->assignee) · {{ $card->assignee->name }}@endif
                        </p>
                        @if ($canMove)
                            <form wire:submit.prevent="move({{ $card->id }})" style="display:flex; gap:0.4rem; margin-top:0.5rem; align-items:center">
                                <label for="target-{{ $card->id }}" style="position:absolute; width:1px; height:1px; overflow:hidden; clip:rect(0 0 0 0)">Move {{ $card->reference }} to stage</label>
                                <select id="target-{{ $card->id }}" wire:model="targets.{{ $card->id }}" style="flex:1; padding:0.3rem 0.4rem; border:1px solid var(--gray-300); border-radius:0.4rem; font-size:0.8rem">
                                    <option value="">Move to…</option>
                                    @foreach ($stages as $s)
                                        @if ($s !== $card->stage)<option value="{{ $s->value }}">{{ $s->label() }}</option>@endif
                                    @endforeach
                                </select>
                                <x-filament::button type="submit" size="xs" color="gray">Move</x-filament::button>
                            </form>
                        @endif
                    </article>
                @empty
                    <p style="font-size:0.8rem; color:var(--gray-500); margin:0">No opportunities at this stage.</p>
                @endforelse
                @if ($column['count'] > $column['cards']->count())
                    <a href="{{ $column['listUrl'] }}" style="font-size:0.8rem; text-decoration:underline">Showing the first {{ $column['cards']->count() }} by close date. View all {{ $column['count'] }} in the list</a>
                @endif
            </section>
        @endforeach
    </div>
</x-filament-panels::page>

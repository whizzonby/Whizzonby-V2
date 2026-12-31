{{-- Email templates (Sprint 6 §27): sample-text previews in a sandboxed frame (no scripts, no links followed). --}}
<x-filament-panels::page>
    <div style="display:grid; grid-template-columns:minmax(14rem, 18rem) 1fr; gap:1.25rem; align-items:start" class="max-md:!grid-cols-1">
        <nav aria-label="Templates">
            <ul style="list-style:none; margin:0; padding:0; display:flex; flex-direction:column; gap:0.25rem">
                @foreach ($templates as $k => $label)
                    <li>
                        <button type="button" wire:click="$set('selected', '{{ $k }}')" aria-current="{{ $key === $k ? 'true' : 'false' }}"
                            style="width:100%; text-align:left; padding:0.55rem 0.75rem; border-radius:0.5rem; border:1px solid {{ $key === $k ? 'var(--primary-600)' : 'var(--gray-200)' }}; background:{{ $key === $k ? 'var(--primary-50)' : 'white' }}; font-size:0.875rem">
                            {{ $label }}
                        </button>
                    </li>
                @endforeach
            </ul>
            <p style="margin-top:0.75rem; font-size:0.78rem; color:var(--gray-500)">Every template has a plain-text version, identifies the company from verified settings only, and marketing templates carry one-click unsubscribe. No tracking pixels.</p>
        </nav>
        <iframe title="Preview: {{ $templates[$key] }}" sandbox="" srcdoc="{{ $html }}" style="width:100%; height:75vh; border:1px solid var(--gray-200); border-radius:0.75rem; background:#fff"></iframe>
    </div>
</x-filament-panels::page>

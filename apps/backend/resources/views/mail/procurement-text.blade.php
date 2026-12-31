{{-- text/plain template: output is not HTML, so values are not entity-encoded. --}}
{!! $heading !!}

@foreach ($paragraphs as $p)
{!! $p !!}

@endforeach
@if (! empty($facts))
@foreach ($facts as $label => $value)
{!! $label !!}: {!! $value !!}
@endforeach

@endif
@if ($action)
{!! $action['label'] !!}:
{!! $action['url'] !!}

@endif
@if ($footnote)
{!! $footnote !!}

@endif
Whizzonby

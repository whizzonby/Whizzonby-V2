{{-- Plain-text alternative. Inline markup is stripped; nothing is output as HTML. --}}
@if ($firstName)Hello {!! e($firstName) !!},

@endif
@if (!empty($content['intro'])){!! html_entity_decode(strip_tags($content['intro'])) !!}

@endif
@foreach ($content['sections'] as $s)
@if ($s['heading']){!! $s['heading'] !!}
@endif
@if ($s['html']){!! html_entity_decode(strip_tags($s['html'])) !!}
@endif

@endforeach
@foreach ($articles as $a)
- {!! $a['title'] !!}: {!! $a['url'] !!}
@endforeach
@if (!empty($content['cta']))

{!! $content['cta']['label'] !!}: {!! $site.$content['cta']['path'] !!}
@endif
@if (!empty($content['closing']))

{!! $content['closing'] !!}
@endif

--
You subscribed to Whizzonby Insights.
Manage preferences: {!! $preferencesUrl !!}
Unsubscribe (one click): {!! $unsubscribeUrl !!}

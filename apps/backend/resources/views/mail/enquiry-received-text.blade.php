{{-- text/plain template: output is not HTML, so values are not entity-encoded. --}}
New website enquiry {!! $e->reference !!}

Category: {!! $e->category->label() !!}
Name: {!! $e->full_name !!}
Organisation: {!! $e->organisation ?? 'Not provided' !!}
Email: {!! $e->email !!}
Telephone: {!! $e->phone ?? 'Not provided' !!}
Country: {!! config('countries.'.$e->country, $e->country) !!}
Budget: {!! $e->budget?->label() ?? 'Not provided' !!}
Expected start: {!! $e->expected_start?->format('j F Y') ?? 'Not provided' !!}
@foreach ($e->contextLines() + ($e->procurementDetail?->lines() ?? []) as $label => $value)
{!! $label !!}: {!! $value !!}
@endforeach

Summary:
{!! $e->description !!}

Open in the administration panel (sign-in required): {!! $adminUrl !!}

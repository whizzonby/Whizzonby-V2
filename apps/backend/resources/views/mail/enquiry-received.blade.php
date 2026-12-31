@component('mail.layout', ['title' => 'New website enquiry'])
<p style="margin:0 0 16px 0;font-size:17px;font-weight:bold;">New website enquiry {{ $e->reference }}</p>
<table role="presentation" cellpadding="0" cellspacing="0" style="width:100%;border-collapse:collapse;font-size:14px;">
  @foreach ([
      'Category' => $e->category->label(),
      'Name' => $e->full_name,
      'Organisation' => $e->organisation ?? 'Not provided',
      'Email' => $e->email,
      'Telephone' => $e->phone ?? 'Not provided',
      'Country' => config('countries.'.$e->country, $e->country),
      'Budget' => $e->budget?->label() ?? 'Not provided',
      'Expected start' => $e->expected_start?->format('j F Y') ?? 'Not provided',
      'Received' => $e->created_at->timezone('Europe/London')->format('j F Y, H:i T'),
  ] + $e->contextLines() + ($e->procurementDetail?->lines() ?? []) as $label => $value)
  <tr>
    <td style="padding:6px 12px 6px 0;color:#4B5663;vertical-align:top;width:140px;">{{ $label }}</td>
    <td style="padding:6px 0;vertical-align:top;">{{ $value }}</td>
  </tr>
  @endforeach
</table>
<p style="margin:20px 0 6px 0;font-weight:bold;">Project or enquiry summary</p>
<div style="white-space:pre-wrap;background:#F5F5F0;padding:12px 14px;border-left:3px solid #235B80;">{{ $e->description }}</div>
<p style="margin:24px 0 0 0;">
  <a href="{{ $adminUrl }}" style="display:inline-block;background:#10243A;color:#FFFFFF;text-decoration:none;padding:10px 18px;font-weight:bold;">Open in the administration panel</a>
</p>
<p style="margin:16px 0 0 0;font-size:12px;color:#4B5663;">Opening the record requires an administrator sign-in. This email contains personal data. Don't forward it outside the team handling the enquiry.</p>
@endcomponent

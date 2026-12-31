{{-- Procurement emails (Sprint 4 §38). Every value is escaped with {{ }}; nothing is output raw. --}}
@component('mail.layout', ['title' => $heading])
<h1 style="margin:0 0 16px 0;font-size:18px;line-height:1.4;color:#10243A;">{{ $heading }}</h1>
@foreach ($paragraphs as $p)
<p style="margin:0 0 16px 0;">{{ $p }}</p>
@endforeach
@if (! empty($facts))
<table role="presentation" cellpadding="0" cellspacing="0" style="width:100%;margin:0 0 16px 0;border-collapse:collapse;font-size:14px;">
@foreach ($facts as $label => $value)
  <tr>
    <th scope="row" style="text-align:left;vertical-align:top;padding:6px 12px 6px 0;border-bottom:1px solid #E3E5E8;color:#4A5563;font-weight:normal;width:40%;">{{ $label }}</th>
    <td style="padding:6px 0;border-bottom:1px solid #E3E5E8;">{{ $value }}</td>
  </tr>
@endforeach
</table>
@endif
@if ($action)
<p style="margin:8px 0 24px 0;"><a href="{{ $action['url'] }}" rel="noreferrer" style="display:inline-block;background:#10243A;color:#FFFFFF;padding:12px 20px;text-decoration:none;font-weight:bold;">{{ $action['label'] }}</a></p>
<p style="margin:0 0 16px 0;font-size:13px;color:#4A5563;">If the button doesn't work, copy this address into your browser:<br><span style="word-break:break-all;">{{ $action['url'] }}</span></p>
@endif
@if ($footnote)
<p style="margin:0 0 16px 0;font-size:13px;color:#4A5563;">{{ $footnote }}</p>
@endif
<p style="margin:0;">Whizzonby</p>
@endcomponent

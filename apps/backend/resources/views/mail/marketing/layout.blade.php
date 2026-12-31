{{--
  Marketing and newsletter email layout (Sprint 6 §27). Table-based for email clients, 600px,
  navy/teal, system fonts. The logo is decorative: the brand name is also in text, so no essential
  information depends on images. Company identification uses verified settings only. Marketing
  messages carry a visible unsubscribe link; transactional ones (confirmations) say why they were sent.
  Every variable is escaped except $slot, which is built from sanitised content only.
--}}
@php
  $legal = \App\Modules\Settings\SettingsRegistry::verifiedValue('legal', 'legal_name');
  $office = \App\Modules\Settings\SettingsRegistry::verifiedValue('legal', 'registered_office');
  $site = rtrim((string) config('whizzonby.frontend_url'), '/');
@endphp
<!doctype html>
<html lang="en-GB">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="color-scheme" content="light">
<title>{{ $title ?? 'Whizzonby' }}</title>
</head>
<body style="margin:0;padding:0;background:#F5F5F0;font-family:Arial,Helvetica,sans-serif;color:#202830;-webkit-text-size-adjust:100%;">
@if (!empty($preheader))
<div style="display:none;max-height:0;overflow:hidden;mso-hide:all;">{{ $preheader }}</div>
@endif
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#F5F5F0;padding:24px 12px;">
  <tr><td align="center">
    <table role="presentation" width="600" cellpadding="0" cellspacing="0" style="max-width:600px;width:100%;background:#FFFFFF;border-top:4px solid #10243A;">
      <tr><td style="padding:24px 32px 4px 32px;">
        <img src="{{ $site }}/brand/whizzonby-logo-dark-text.png" width="140" height="34" alt="Whizzonby" style="display:block;border:0;height:auto;max-width:140px;">
      </td></tr>
      @if (!empty($eyebrow))
      <tr><td style="padding:16px 32px 0 32px;font-size:12px;letter-spacing:1.2px;text-transform:uppercase;font-weight:bold;color:#176B60;">{{ $eyebrow }}</td></tr>
      @endif
      <tr><td style="padding:12px 32px 28px 32px;font-size:16px;line-height:1.6;">
        {{ $slot }}
      </td></tr>
      <tr><td style="padding:20px 32px 28px 32px;border-top:1px solid #E3E6EA;font-size:12px;line-height:1.6;color:#4A5563;">
        @if (!empty($unsubscribeUrl))
          You are receiving this because you subscribed to Whizzonby Insights.
          <a href="{{ $preferencesUrl }}" style="color:#10243A;">Manage your preferences</a> or
          <a href="{{ $unsubscribeUrl }}" style="color:#10243A;">unsubscribe</a>. Unsubscribing takes one click and needs no reason.<br>
        @else
          {{ $why ?? 'You are receiving this email because of an action taken on whizzonby.com.' }}<br>
        @endif
        {{ $legal ?: 'Whizzonby' }}@if ($office) · {{ str_replace(["\r\n", "\n"], ', ', (string) $office) }}@endif
      </td></tr>
    </table>
  </td></tr>
</table>
</body>
</html>

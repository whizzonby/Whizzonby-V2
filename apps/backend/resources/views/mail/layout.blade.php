{{-- Shared email layout. All variables are escaped; no submitted content is output unescaped. --}}
<!doctype html>
<html lang="en-GB">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width"><title>{{ $title ?? 'Whizzonby' }}</title></head>
<body style="margin:0;padding:0;background:#F5F5F0;font-family:Arial,Helvetica,sans-serif;color:#202830;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#F5F5F0;padding:24px 0;">
  <tr><td align="center">
    <table role="presentation" width="600" cellpadding="0" cellspacing="0" style="max-width:600px;width:100%;background:#FFFFFF;border-top:4px solid #10243A;">
      <tr><td style="padding:28px 32px 8px 32px;font-size:20px;font-weight:bold;color:#10243A;">Whizzonby</td></tr>
      <tr><td style="padding:8px 32px 32px 32px;font-size:15px;line-height:1.6;">
        {{ $slot }}
      </td></tr>
    </table>
  </td></tr>
</table>
</body>
</html>

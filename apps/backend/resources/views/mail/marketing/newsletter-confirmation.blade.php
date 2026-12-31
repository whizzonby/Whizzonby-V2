@component('mail.marketing.layout', ['title' => 'Confirm your subscription', 'preheader' => 'One click to confirm: we won’t send anything until you do.',
    'why' => 'Someone (hopefully you) entered this address on whizzonby.com. If it wasn’t you, ignore this email and nothing more will be sent.'])
<h1 style="margin:0 0 16px 0;font-size:24px;line-height:1.3;color:#10243A;">Please confirm your subscription</h1>
<p style="margin:0 0 16px 0;">{{ $firstName ? 'Hello '.$firstName.',' : 'Hello,' }}</p>
<p style="margin:0 0 20px 0;">You asked to receive the Whizzonby Insights newsletter: practical articles on software engineering, cloud, security, data and digital transformation. Confirm below to start receiving it.</p>
<table role="presentation" cellpadding="0" cellspacing="0" style="margin:0 0 20px 0;"><tr><td style="background:#10243A;">
  <a href="{{ $confirmUrl }}" style="display:inline-block;padding:14px 24px;font-size:16px;font-weight:bold;color:#FFFFFF;text-decoration:none;">Confirm subscription</a>
</td></tr></table>
<p style="margin:0 0 8px 0;font-size:14px;color:#4A5563;">This link expires in {{ $days }} days. If the button doesn’t work, copy this address into your browser:</p>
<p style="margin:0;font-size:13px;word-break:break-all;color:#4A5563;">{{ $confirmUrl }}</p>
@endcomponent

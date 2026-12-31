{{-- Internal notification email (Sprint 5 §34). Staff only. Every value is escaped. --}}
@component('mail.layout', ['title' => $titleLine])
<h1 style="margin:0 0 16px 0;font-size:18px;line-height:1.4;color:#10243A;">{{ $titleLine }}</h1>
@if ($bodyLine)
<p style="margin:0 0 16px 0;">{{ $bodyLine }}</p>
@endif
@if ($url)
<p style="margin:8px 0 24px 0;"><a href="{{ $url }}" rel="noreferrer" style="display:inline-block;background:#10243A;color:#FFFFFF;padding:12px 20px;text-decoration:none;font-weight:bold;">Open in the admin panel</a></p>
@endif
<p style="margin:0 0 16px 0;font-size:13px;color:#4A5563;">You receive this because you turned on email for this notification type. Change it under My notifications in the admin panel.</p>
@endcomponent

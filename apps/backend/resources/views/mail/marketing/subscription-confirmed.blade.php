@component('mail.marketing.layout', ['title' => 'Subscription confirmed', 'preheader' => 'You’re subscribed to Whizzonby Insights.',
    'why' => 'You confirmed a newsletter subscription on whizzonby.com.'])
<h1 style="margin:0 0 16px 0;font-size:24px;line-height:1.3;color:#10243A;">You’re subscribed</h1>
<p style="margin:0 0 16px 0;">{{ $firstName ? 'Thank you, '.$firstName.'.' : 'Thank you.' }} Your subscription to Whizzonby Insights is confirmed. We send at most one newsletter a month, plus occasional articles on the topics you chose.</p>
<p style="margin:0 0 16px 0;">You can change your topics or unsubscribe at any time, without logging in:</p>
<p style="margin:0 0 8px 0;"><a href="{{ $preferencesUrl }}" style="color:#10243A;font-weight:bold;">Manage your preferences</a></p>
<p style="margin:0;"><a href="{{ $unsubscribeUrl }}" style="color:#10243A;">Unsubscribe</a></p>
@endcomponent

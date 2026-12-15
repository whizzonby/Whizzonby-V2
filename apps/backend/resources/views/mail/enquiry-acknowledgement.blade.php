@component('mail.layout', ['title' => 'Enquiry received'])
<p style="margin:0 0 16px 0;">Dear {{ $e->full_name }},</p>
<p style="margin:0 0 16px 0;">Thank you for contacting Whizzonby. We have received your enquiry and a member of our team will review it.</p>
<p style="margin:0 0 16px 0;">Your reference is <strong>{{ $e->reference }}</strong>. Please quote it if you contact us about this enquiry.</p>
<p style="margin:0 0 16px 0;">If you did not submit an enquiry on our website, you can ignore this email.</p>
<p style="margin:0;">Whizzonby</p>
@endcomponent

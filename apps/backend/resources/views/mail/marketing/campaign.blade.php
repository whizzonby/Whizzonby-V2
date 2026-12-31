{{--
  Marketing campaign email (Sprint 6 §27). One template file with four layouts:
  insights_digest, announcement, featured_article, partnership_update. Text comes from
  EmailContent (sanitised inline markup only); article cards from live Insights.
--}}
@component('mail.marketing.layout', ['title' => $subject, 'preheader' => $preheader, 'eyebrow' => $eyebrow,
    'unsubscribeUrl' => $unsubscribeUrl, 'preferencesUrl' => $preferencesUrl])
@if ($firstName)<p style="margin:0 0 16px 0;">Hello {{ $firstName }},</p>@endif
@if (!empty($content['intro']))<p style="margin:0 0 20px 0;">{!! $content['intro'] !!}</p>@endif

@if ($template === 'featured_article' && !empty($articles[0]))
  @php $a = $articles[0]; @endphp
  <h1 style="margin:0 0 8px 0;font-size:24px;line-height:1.3;color:#10243A;"><a href="{{ $a['url'] }}" style="color:#10243A;text-decoration:none;">{{ $a['title'] }}</a></h1>
  @if ($a['topic'])<p style="margin:0 0 12px 0;font-size:13px;color:#176B60;font-weight:bold;">{{ $a['topic'] }} · {{ $a['reading_minutes'] }} min read</p>@endif
  @if ($a['summary'])<p style="margin:0 0 16px 0;">{{ $a['summary'] }}</p>@endif
  <p style="margin:0 0 24px 0;"><a href="{{ $a['url'] }}" style="color:#10243A;font-weight:bold;">Read the article</a></p>
@endif

@foreach ($content['sections'] as $s)
  @if ($s['heading'])<h2 style="margin:24px 0 8px 0;font-size:19px;line-height:1.35;color:#10243A;">{{ $s['heading'] }}</h2>@endif
  @if ($s['html'])<p style="margin:0 0 16px 0;">{!! $s['html'] !!}</p>@endif
@endforeach

@if ($template !== 'featured_article' && $articles !== [])
  <h2 style="margin:24px 0 12px 0;font-size:19px;color:#10243A;">{{ $template === 'insights_digest' ? 'Recent insights' : 'Further reading' }}</h2>
  @foreach ($articles as $a)
  <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:0 0 16px 0;border-left:3px solid #176B60;">
    <tr><td style="padding:2px 0 2px 14px;">
      @if ($a['topic'])<p style="margin:0 0 4px 0;font-size:12px;color:#176B60;font-weight:bold;text-transform:uppercase;letter-spacing:1px;">{{ $a['topic'] }}</p>@endif
      <p style="margin:0 0 4px 0;font-size:17px;font-weight:bold;"><a href="{{ $a['url'] }}" style="color:#10243A;text-decoration:none;">{{ $a['title'] }}</a></p>
      @if ($a['summary'])<p style="margin:0;font-size:15px;color:#202830;">{{ $a['summary'] }}</p>@endif
    </td></tr>
  </table>
  @endforeach
@endif

@if (!empty($content['cta']))
<table role="presentation" cellpadding="0" cellspacing="0" style="margin:20px 0;"><tr><td style="background:#10243A;">
  <a href="{{ $site.$content['cta']['path'] }}" style="display:inline-block;padding:13px 22px;font-size:15px;font-weight:bold;color:#FFFFFF;text-decoration:none;">{{ $content['cta']['label'] }}</a>
</td></tr></table>
@endif
@if (!empty($content['closing']))<p style="margin:16px 0 0 0;">{{ $content['closing'] }}</p>@endif
@endcomponent

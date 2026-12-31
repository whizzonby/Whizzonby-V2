{{--
  Capability statement (Sprint 4 §22–§23). Rendered by Dompdf from a data snapshot.
  Every value is escaped. Only local assets (resources/pdf) are referenced; remote loading is off.
  Palette: navy/teal only (the logo is the only violet element, by owner decision).
--}}
<!doctype html>
<html lang="en-GB">
<head>
<meta charset="utf-8">
<title>{{ $s['title'] }}</title>
<style>
  @font-face { font-family: 'Inter'; font-weight: normal; font-style: normal; src: url('fonts/Inter-Regular.ttf') format('truetype'); }
  @font-face { font-family: 'Inter'; font-weight: normal; font-style: italic; src: url('fonts/Inter-Italic.ttf') format('truetype'); }
  @font-face { font-family: 'Inter'; font-weight: 600; font-style: normal; src: url('fonts/Inter-SemiBold.ttf') format('truetype'); }
  @font-face { font-family: 'Inter'; font-weight: bold; font-style: normal; src: url('fonts/Inter-Bold.ttf') format('truetype'); }
  @font-face { font-family: 'Manrope'; font-weight: 600; font-style: normal; src: url('fonts/Manrope-600.ttf') format('truetype'); }
  @font-face { font-family: 'Manrope'; font-weight: bold; font-style: normal; src: url('fonts/Manrope-700.ttf') format('truetype'); }

  @page { size: A4 portrait; margin: 26mm 18mm 20mm 18mm; }
  * { box-sizing: border-box; }
  body { font-family: 'Inter', sans-serif; font-size: 9pt; line-height: 1.36; color: #202830; margin: 0; }

  header.page-header { position: fixed; top: -18mm; left: 0; right: 0; height: 12mm; border-bottom: 0.6pt solid #D5DAE0; }
  header.page-header img { height: 7.5mm; }
  header.page-header .doc { position: absolute; right: 0; top: 2.6mm; font-size: 7.2pt; line-height: 1.25; color: #4A5563; text-align: right; }
  footer.page-footer { position: fixed; bottom: -13mm; left: 0; right: 0; height: 8mm; border-top: 0.6pt solid #D5DAE0; padding-top: 2mm; font-size: 7.5pt; color: #4A5563; }

  .draft-banner { border: 0.8pt solid #9A3412; color: #9A3412; padding: 2.5mm 3mm; margin-bottom: 5mm; font-size: 8pt; }
  .draft-banner strong { font-weight: bold; }
  .draft-banner ul { margin: 1.5mm 0 0 4mm; padding: 0; }

  .eyebrow { font-size: 7.5pt; letter-spacing: 1.2pt; text-transform: uppercase; color: #176B60; font-weight: 600; margin: 0 0 2mm 0; }
  h1 { font-family: 'Manrope', sans-serif; font-weight: bold; font-size: 21pt; line-height: 1.18; color: #10243A; margin: 0 0 2.5mm 0; }
  .audience { font-size: 10pt; color: #4A5563; margin: 0 0 3mm 0; }
  .meta { font-size: 7.8pt; color: #4A5563; margin: 0 0 4mm 0; }
  .rule { height: 1.4pt; width: 22mm; background: #176B60; margin: 0 0 6mm 0; }

  h2 { font-family: 'Manrope', sans-serif; font-weight: bold; font-size: 11.5pt; color: #10243A; margin: 0 0 2.5mm 0; padding-bottom: 1.5mm; border-bottom: 0.6pt solid #D5DAE0; }
  h3 { font-family: 'Manrope', sans-serif; font-weight: 600; font-size: 9.8pt; color: #10243A; margin: 0 0 1mm 0; }
  p { margin: 0 0 2.5mm 0; }
  section { margin: 0 0 5.5mm 0; }
  .keep { page-break-inside: avoid; }
  .lead { font-size: 10pt; line-height: 1.45; color: #202830; }
  .muted { color: #4A5563; }
  .small { font-size: 8.1pt; line-height: 1.36; }

  table.facts { width: 100%; border-collapse: collapse; font-size: 8.6pt; }
  table.facts th { text-align: left; font-weight: 600; color: #4A5563; width: 34%; padding: 1.3mm 3mm 1.3mm 0; border-bottom: 0.5pt solid #E3E6EA; vertical-align: top; }
  table.facts td { padding: 1.3mm 0; border-bottom: 0.5pt solid #E3E6EA; vertical-align: top; }

  table.grid { width: 100%; border-collapse: collapse; }
  table.grid { margin: 0 0 3.2mm 0; }
  table.grid td { width: 50%; vertical-align: top; padding: 0; }
  table.grid td.left { padding-right: 5mm; }
  ul.points { margin: 1mm 0 0 0; padding: 0 0 0 3.6mm; }
  ul.points li { margin: 0 0 0.2mm 0; }

  .service { border-left: 1.6pt solid #235B80; padding-left: 3mm; }
  .project { border: 0.6pt solid #D5DAE0; padding: 3mm 3.5mm; margin: 0 0 3mm 0; page-break-inside: avoid; }
  .project .label { font-size: 7.6pt; color: #176B60; font-weight: 600; margin: 0 0 1mm 0; }
  .tags { font-size: 8pt; color: #235B80; }
  .industries span { white-space: nowrap; }
  .contact { background: #F4F6F8; padding: 4mm 5mm; page-break-inside: avoid; }
  .contact table.facts th, .contact table.facts td { border-bottom-color: #E0E4E9; }
</style>
</head>
<body>
<header class="page-header">
  <img src="{{ $logo }}" alt="Whizzonby">
  <div class="doc">{{ $s['title'] }}<br>{{ $draft ? 'Draft preview' : 'Version '.($s['version'] ?? '').' · '.$issueDate }}</div>
</header>
<footer class="page-footer">
  {{ $s['company']['legal_name'] ?? $s['company']['brand_name'] }}@if (!empty($s['company']['website'])) · {{ preg_replace('~^https?://~', '', $s['company']['website']) }}@endif
</footer>

<main>
@if ($draft)
  <div class="draft-banner">
    <strong>Draft preview. Not approved for distribution.</strong> Generated {{ $issueDate }} from the data currently approved in the platform.
    @if (!empty($missing))
      Before this statement can be approved:
      <ul>@foreach ($missing as $m)<li>{{ $m }}</li>@endforeach</ul>
    @endif
  </div>
@endif

<p class="eyebrow">Capability statement</p>
<h1>{{ $s['title'] }}</h1>
@if (!empty($s['audience']))<p class="audience">For {{ \Illuminate\Support\Str::lcfirst($s['audience']) }}</p>@endif
<p class="meta">{{ $draft ? 'Draft' : 'Version '.($s['version'] ?? '') }} · Issued {{ $issueDate }}</p>
<div class="rule"></div>

<section>
  <h2>Company overview</h2>
  @if (!empty($s['company']['description']))<p class="lead">{{ $s['company']['description'] }}</p>@endif
  @if (!empty($s['positioning']))<p>{{ $s['positioning'] }}</p>@endif
</section>

@php
  $facts = array_filter([
    'Registered name' => $s['company']['legal_name'] ?? null,
    'Trading name' => $s['company']['trading_name'] ?? null,
    'Company type' => $s['company']['company_type'] ?? null,
    'Company number' => $s['company']['company_number'] ?? null,
    'Country of incorporation' => $s['company']['country_of_incorporation'] ?? null,
    'Registered office' => $s['company']['registered_office'] ?? null,
    'Website' => $s['company']['website'] ?? null,
  ]);
@endphp
@if (!empty($facts))
<section class="keep">
  <h2>Corporate information</h2>
  <table class="facts">
    @foreach ($facts as $label => $value)<tr><th scope="row">{{ $label }}</th><td>{{ $value }}</td></tr>@endforeach
  </table>
</section>
@endif

@if (!empty($s['services']))
<section>
  {{-- The heading travels with the first row of services, so it is never left alone at the foot of a page. --}}
  @foreach (array_chunk($s['services'], 2) as $r => $row)
    <div class="keep">
      @if ($r === 0)<h2>Core capabilities</h2>@endif
      <table class="grid">
        <tr>
          @foreach ($row as $i => $svc)
            <td class="{{ $i === 0 ? 'left' : '' }}">
              <div class="service">
                <h3>{{ $svc['title'] }}</h3>
                <p class="small">{{ $svc['summary'] }}</p>
                @if (!empty($svc['capabilities']))
                  <ul class="points small">@foreach (array_slice($svc['capabilities'], 0, count($s['services']) > 4 ? 3 : 5) as $c)<li>{{ $c }}</li>@endforeach</ul>
                @endif
              </div>
            </td>
          @endforeach
          @if (count($row) === 1)<td></td>@endif
        </tr>
      </table>
    </div>
  @endforeach
</section>
@endif

@if (!empty($s['industries']))
<section class="keep">
  <h2>Sectors we serve</h2>
  @if (count($s['industries']) > 4)
    <p class="tags" style="font-size:9pt;">{{ implode(' · ', array_column($s['industries'], 'title')) }}</p>
  @else
    <table class="grid">
      @foreach (array_chunk($s['industries'], 2) as $row)
        <tr>
          @foreach ($row as $i => $ind)
            <td class="{{ $i === 0 ? 'left' : '' }}"><h3>{{ $ind['title'] }}</h3><p class="small">{{ $ind['summary'] }}</p></td>
          @endforeach
          @if (count($row) === 1)<td></td>@endif
        </tr>
      @endforeach
    </table>
  @endif
  <p class="small muted" style="margin:0;">Sectors Whizzonby's services are designed for. Listing a sector does not imply existing contracts in it.</p>
</section>
@endif

@if (!empty($s['methodology']))
<section class="keep">
  <h2>Delivery methodology</h2>
  @foreach (preg_split('/\R{2,}/', trim($s['methodology'])) as $para)<p>{{ $para }}</p>@endforeach
</section>
@endif

@if (!empty($s['projects']))
<section>
  @foreach ($s['projects'] as $n => $p)
    <div class="keep">
      @if ($n === 0)<h2>Approved engineering experience</h2>@endif
      <div class="project">
        <p class="label">{{ $p['classification'] }} · {{ $p['status'] }}</p>
        <h3>{{ $p['title'] }}</h3>
        @if (!empty($p['summary']))<p class="small">{{ $p['summary'] }}</p>@endif
        @if (!empty($p['technologies']))<p class="tags" style="margin:0;">{{ implode(' · ', $p['technologies']) }}</p>@endif
      </div>
    </div>
  @endforeach
</section>
@endif

@if (!empty($s['technologies']))
<section class="keep">
  <h2>Relevant technologies</h2>
  <p class="tags">{{ implode(' · ', $s['technologies']) }}</p>
</section>
@endif

@if (!empty($s['security_quality']))
<section class="keep">
  <h2>Security and quality approach</h2>
  @foreach (preg_split('/\R{2,}/', trim($s['security_quality'])) as $para)<p>{{ $para }}</p>@endforeach
</section>
@endif

@if (!empty($s['credentials']))
<section class="keep">
  <h2>Verified certifications</h2>
  <table class="facts">
    @foreach ($s['credentials'] as $c)
      <tr><th scope="row">{{ $c['name'] }}</th><td>{{ $c['issuer'] }}@if (!empty($c['scope'])). Scope: {{ $c['scope'] }}@endif @if (!empty($c['expires_on']))<span class="muted"> (valid until {{ $c['expires_on'] }})</span>@endif</td></tr>
    @endforeach
  </table>
</section>
@endif

<section class="contact">
  <h2 style="border-bottom:none;padding-bottom:0;">Procurement contact</h2>
  @php
    $contact = array_filter([
      'Contact' => $s['contact']['label'] ?? null,
      'Email' => $s['contact']['email'] ?? null,
      'Telephone' => $s['contact']['phone'] ?? null,
      'Website' => $s['company']['website'] ?? null,
    ]);
  @endphp
  @if (!empty($contact))
    <table class="facts">@foreach ($contact as $label => $value)<tr><th scope="row">{{ $label }}</th><td>{{ $value }}</td></tr>@endforeach</table>
  @else
    <p class="small muted">No verified contact details yet.</p>
  @endif
  <p class="small muted" style="margin:3mm 0 0 0;">This statement describes capabilities. It is not an offer, a declaration of eligibility for any procurement, or a claim of certification beyond those listed as verified above.</p>
</section>
</main>
</body>
</html>

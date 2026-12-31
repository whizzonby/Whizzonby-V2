{{--
  Commercial proposal (Sprint 5 §24–§25). Rendered by Dompdf from an approved data snapshot ($p).
  Every value is escaped; only local assets (resources/pdf) are referenced; remote loading is off.
  Palette: navy/teal only (the logo is the only violet element, by owner decision).
  Pagination: sections may break across pages; only small blocks (tables, the contact panel)
  are kept together, so no page is left holding a single short block.
--}}
<!doctype html>
<html lang="en-GB">
<head>
<meta charset="utf-8">
<title>{{ $p['title'] }}</title>
<style>
@include('pdf.partials.styles')
  .commercial td.num, .commercial th.num { text-align: right; white-space: nowrap; }
  table.commercial { width: 100%; border-collapse: collapse; font-size: 8.4pt; margin: 0 0 3mm 0; }
  table.commercial th { text-align: left; font-weight: 600; color: #4A5563; padding: 1.4mm 2mm 1.4mm 0; border-bottom: 0.8pt solid #10243A; }
  table.commercial td { padding: 1.4mm 2mm 1.4mm 0; border-bottom: 0.5pt solid #E3E6EA; vertical-align: top; }
  table.commercial tr.total td { font-weight: bold; border-bottom: none; border-top: 0.8pt solid #10243A; }
  ol.milestones { margin: 1mm 0 0 0; padding: 0 0 0 4.2mm; }
  ol.milestones li { margin: 0 0 0.8mm 0; }
  .recipient { margin: 0 0 4mm 0; }
  .text { white-space: pre-line; }
</style>
</head>
<body>
<header class="page-header">
  <img src="{{ $logo }}" alt="Whizzonby">
  <div class="doc">{{ $p['reference'] }} · {{ \Illuminate\Support\Str::limit($p['title'], 70) }}<br>{{ $draft ? 'Draft preview' : 'Version '.$p['version'].' · '.$p['issue_date'] }}</div>
</header>
<footer class="page-footer">
  {{ $p['company']['legal_name'] ?? 'Whizzonby' }}@if (!empty($p['company']['website'])) · {{ preg_replace('~^https?://~', '', $p['company']['website']) }}@endif · Commercial in confidence
</footer>

<main>
@if ($draft)
  <div class="draft-banner">
    <strong>Draft preview. Not approved for release.</strong> Generated {{ $p['issue_date'] }} from the current working copy.
    @if (!empty($missing))
      Before this proposal can be approved:
      <ul>@foreach ($missing as $m)<li>{{ $m }}</li>@endforeach</ul>
    @endif
  </div>
@endif

<p class="eyebrow">Proposal {{ $p['reference'] }}</p>
<h1>{{ $p['title'] }}</h1>
<div class="recipient">
  <p class="audience">Prepared for {{ $p['organisation'] ?? 'the client' }}@if (!empty($p['contact'])), attention {{ $p['contact'] }}@endif</p>
  <p class="meta">{{ $draft ? 'Draft' : 'Version '.$p['version'] }} · Issued {{ $p['issue_date'] }}@if (!empty($p['validity_on'])) · Valid until {{ $p['validity_on'] }}@endif</p>
</div>
<div class="rule"></div>

@if (!empty($p['executive_summary']))
<section>
  <h2>1. Executive summary</h2>
  <p class="lead text">{{ $p['executive_summary'] }}</p>
</section>
@endif

@php $n = 1; @endphp
@foreach ([
    'client_requirements' => 'Our understanding of your requirements',
    'proposed_solution' => 'Proposed technical solution',
    'scope_of_work' => 'Scope of work',
  ] as $key => $heading)
  @if (!empty($p[$key]))
  @php $n++; @endphp
  <section>
    <h2>{{ $n }}. {{ $heading }}</h2>
    <p class="text">{{ $p[$key] }}</p>
  </section>
  @endif
@endforeach

@if (!empty($p['deliverables']))
@php $n++; @endphp
<section>
  <h2>{{ $n }}. Deliverables</h2>
  <ul class="points">@foreach ($p['deliverables'] as $d)<li>{{ $d }}</li>@endforeach</ul>
</section>
@endif

@if (!empty($p['methodology']))
@php $n++; @endphp
<section>
  <h2>{{ $n }}. Delivery approach</h2>
  <p class="text">{{ $p['methodology'] }}</p>
</section>
@endif

@if (!empty($p['milestones']))
@php $n++; @endphp
<section>
  <h2>{{ $n }}. Timeline and milestones</h2>
  <ol class="milestones">@foreach ($p['milestones'] as $m)<li><strong>{{ $m['title'] }}</strong>@if (!empty($m['timing'])) · {{ $m['timing'] }}@endif</li>@endforeach</ol>
  <p class="small muted">Timings are estimates that depend on the assumptions below and on timely client input.</p>
</section>
@endif

@if (!empty($p['quotation']) || !empty($p['pricing_summary']))
@php $n++; @endphp
<section>
  <h2>{{ $n }}. Commercial proposal</h2>
  @if (!empty($p['pricing_summary']))<p class="text">{{ $p['pricing_summary'] }}</p>@endif
  @if (!empty($p['quotation']))
    @php $q = $p['quotation']; @endphp
    <div class="keep">
    <table class="commercial">
      <thead><tr><th>Item</th><th class="num">Quantity</th><th class="num">Unit price</th><th class="num">Amount</th></tr></thead>
      <tbody>
        @foreach ($q['lines'] as $l)
          <tr><td>{{ $l['description'] }}</td><td class="num">{{ $l['quantity'] }} {{ $l['unit'] }}</td><td class="num">{{ $l['unit_price'] }}</td><td class="num">{{ $l['line_total'] }}</td></tr>
        @endforeach
        @if ($q['discount_total_raw'] !== '0.00')<tr><td colspan="3">Discounts included above</td><td class="num">{{ $q['discount_total'] }}</td></tr>@endif
        @if ($q['tax_total_raw'] !== '0.00')<tr><td colspan="3">Tax included above</td><td class="num">{{ $q['tax_total'] }}</td></tr>@endif
        <tr class="total"><td colspan="3">Total ({{ $q['currency'] }})</td><td class="num">{{ $q['total'] }}</td></tr>
      </tbody>
    </table>
    <p class="small muted">From quotation {{ $q['reference'] }} (version {{ $q['version'] }}). {{ $q['tax_note'] }}</p>
    </div>
  @endif
</section>
@endif

@if (!empty($p['assumptions']) || !empty($p['client_responsibilities']) || !empty($p['exclusions']))
@php $n++; @endphp
<section>
  <h2>{{ $n }}. Assumptions, responsibilities and exclusions</h2>
  @if (!empty($p['assumptions']))<h3>Assumptions</h3><p class="text">{{ $p['assumptions'] }}</p>@endif
  @if (!empty($p['client_responsibilities']))<h3>Client responsibilities</h3><p class="text">{{ $p['client_responsibilities'] }}</p>@endif
  @if (!empty($p['exclusions']))<h3>Exclusions</h3><p class="text">{{ $p['exclusions'] }}</p>@endif
</section>
@endif

@if (!empty($p['projects']))
@php $n++; @endphp
<section>
  <h2>{{ $n }}. Relevant engineering experience</h2>
  @foreach ($p['projects'] as $proj)
    <div class="project"><p class="label">{{ $proj['classification'] }}</p><h3>{{ $proj['title'] }}</h3>@if (!empty($proj['summary']))<p class="small">{{ $proj['summary'] }}</p>@endif</div>
  @endforeach
</section>
@endif

@if (!empty($p['security_quality']))
@php $n++; @endphp
<section>
  <h2>{{ $n }}. Security and quality approach</h2>
  <p class="text">{{ $p['security_quality'] }}</p>
</section>
@endif

@if (!empty($p['commercial_terms']) || !empty($p['validity_on']))
@php $n++; @endphp
<section>
  <h2>{{ $n }}. Terms and validity</h2>
  @if (!empty($p['commercial_terms']))<p class="text">{{ $p['commercial_terms'] }}</p>@endif
  @if (!empty($p['validity_on']))<p>This proposal is valid until {{ $p['validity_on'] }}. It is not a contract: any engagement is subject to a written agreement signed by both parties.</p>@endif
</section>
@endif

@if (!empty($p['next_steps']))
@php $n++; @endphp
<section>
  <h2>{{ $n }}. Next steps</h2>
  <p class="text">{{ $p['next_steps'] }}</p>
</section>
@endif

@php
  $contactFacts = array_filter([
    'Company' => $p['company']['legal_name'] ?? null,
    'Company number' => $p['company']['company_number'] ?? null,
    'Contact' => $p['responsible'] ?? null,
    'Email' => $p['company']['email'] ?? null,
    'Website' => $p['company']['website'] ?? null,
  ]);
@endphp
@if (!empty($contactFacts))
<section class="contact">
  <p class="contact-line"><span class="eyebrow">Contact</span><br>@foreach ($contactFacts as $label => $value)<span class="contact-item"><strong>{{ $label }}:</strong>&nbsp;{{ $value }}</span>@endforeach</p>
</section>
@endif
</main>
</body>
</html>

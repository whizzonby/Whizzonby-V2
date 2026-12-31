{{--
  Quotation (Sprint 5 §26–§27). Rendered by Dompdf from an approved snapshot ($q); amounts are the
  stored decimal results of QuotationCalculator, never recalculated here. Every value is escaped.
--}}
<!doctype html>
<html lang="en-GB">
<head>
<meta charset="utf-8">
<title>{{ $q['title'] }}</title>
<style>
@include('pdf.partials.styles')
  table.commercial { width: 100%; border-collapse: collapse; font-size: 8.3pt; margin: 0 0 4mm 0; }
  table.commercial th { text-align: left; font-weight: 600; color: #4A5563; padding: 1.6mm 1.6mm 1.6mm 0; border-bottom: 0.8pt solid #10243A; }
  table.commercial td { padding: 1.6mm 1.6mm 1.6mm 0; border-bottom: 0.5pt solid #E3E6EA; vertical-align: top; }
  table.commercial .num { text-align: right; white-space: nowrap; }
  table.totals { width: 62%; margin-left: 38%; border-collapse: collapse; font-size: 8.8pt; }
  table.totals th { text-align: left; font-weight: normal; color: #4A5563; padding: 1.3mm 0; }
  table.totals td { text-align: right; padding: 1.3mm 0; white-space: nowrap; }
  table.totals tr.grand th, table.totals tr.grand td { font-weight: bold; color: #10243A; border-top: 0.8pt solid #10243A; padding-top: 2mm; }
  .text { white-space: pre-line; }
</style>
</head>
<body>
<header class="page-header">
  <img src="{{ $logo }}" alt="Whizzonby">
  <div class="doc">Quotation {{ $q['reference'] }}<br>{{ $draft ? 'Draft preview' : 'Version '.$q['version'].' · '.$q['issue_date'] }}</div>
</header>
<footer class="page-footer">
  {{ $q['company']['legal_name'] ?? 'Whizzonby' }}@if (!empty($q['company']['website'])) · {{ preg_replace('~^https?://~', '', $q['company']['website']) }}@endif · Commercial in confidence
</footer>

<main>
@if ($draft)
  <div class="draft-banner">
    <strong>Draft preview. Not approved for release.</strong>
    @if (!empty($missing))
      Before this quotation can be approved:
      <ul>@foreach ($missing as $m)<li>{{ $m }}</li>@endforeach</ul>
    @endif
  </div>
@endif

<p class="eyebrow">Quotation {{ $q['reference'] }}</p>
<h1>{{ $q['title'] }}</h1>
<p class="audience">Prepared for {{ $q['organisation'] ?? 'the client' }}@if (!empty($q['contact'])), attention {{ $q['contact'] }}@endif</p>
<p class="meta">{{ $draft ? 'Draft' : 'Version '.$q['version'] }} · Issued {{ $q['issue_date'] }}@if (!empty($q['validity_on'])) · Valid until {{ $q['validity_on'] }}@endif · {{ $q['pricing_model'] }} · Currency {{ $q['currency'] }}</p>
<div class="rule"></div>

<section>
  <table class="commercial">
    <thead><tr><th>Description</th><th class="num">Quantity</th><th class="num">Unit price</th><th class="num">Discount</th><th class="num">Tax</th><th class="num">Amount</th></tr></thead>
    <tbody>
      @foreach ($q['lines'] as $l)
        <tr>
          <td>{{ $l['description'] }}</td>
          <td class="num">{{ $l['quantity'] }} {{ $l['unit'] }}</td>
          <td class="num">{{ $l['unit_price'] }}</td>
          <td class="num">{{ $l['discount_percent'] === '0.00' ? '—' : $l['discount_percent'].'%' }}</td>
          <td class="num">{{ $l['tax_percent'] === '0.00' ? '—' : $l['tax_percent'].'%' }}</td>
          <td class="num">{{ $l['line_total'] }}</td>
        </tr>
      @endforeach
    </tbody>
  </table>
  <div class="keep">
  <table class="totals">
    <tr><th scope="row">Subtotal</th><td>{{ $q['subtotal'] }}</td></tr>
    @if ($q['discount_total_raw'] !== '0.00')<tr><th scope="row">Discounts</th><td>-{{ $q['discount_total'] }}</td></tr>@endif
    <tr><th scope="row">Tax</th><td>{{ $q['tax_total_raw'] === '0.00' ? 'None applied' : $q['tax_total'] }}</td></tr>
    <tr class="grand"><th scope="row">Total</th><td>{{ $q['total'] }}</td></tr>
  </table>
  </div>
  <p class="small muted">{{ $q['tax_note'] }} Amounts are rounded to the currency's precision on each line; totals are the sum of the lines.</p>
</section>

@if (!empty($q['payment_terms']))
<section>
  <h2>Payment terms</h2>
  <p class="text">{{ $q['payment_terms'] }}</p>
</section>
@endif
@if (!empty($q['notes']))
<section>
  <h2>Notes</h2>
  <p class="text">{{ $q['notes'] }}</p>
</section>
@endif
<section>
  <p class="small muted">This quotation is not a contract or an invoice. Any engagement is subject to a written agreement signed by both parties.@if (!empty($q['validity_on'])) The prices quoted are valid until {{ $q['validity_on'] }}.@endif</p>
</section>

@php
  $contactFacts = array_filter([
    'Company' => $q['company']['legal_name'] ?? null,
    'Company number' => $q['company']['company_number'] ?? null,
    'Email' => $q['company']['email'] ?? null,
    'Website' => $q['company']['website'] ?? null,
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

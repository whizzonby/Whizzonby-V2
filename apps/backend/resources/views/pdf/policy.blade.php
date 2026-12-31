{{--
  Company policy document (rendered by Dompdf through PdfRenderer: remote loading, JavaScript and
  PHP disabled; local assets only). Body HTML comes from the reviewed Markdown in
  resources/policies, converted with raw HTML escaped. Palette: navy/teal only.
--}}
<!doctype html>
<html lang="en-GB">
<head>
<meta charset="utf-8">
<title>{{ $title }}</title>
<style>
@include('pdf.partials.styles')
  .eyebrow { font-size: 7.5pt; letter-spacing: 1.2pt; text-transform: uppercase; color: #176B60; font-weight: 600; margin: 0 0 2mm 0; }
  h1 { font-family: 'Manrope', sans-serif; font-weight: bold; font-size: 20pt; line-height: 1.18; color: #10243A; margin: 0 0 3mm 0; }
  .rule { height: 1.4pt; width: 22mm; background: #176B60; margin: 0 0 5mm 0; }
  .summary { font-size: 10pt; color: #4A5563; margin: 0 0 5mm 0; }
  table.control { width: 100%; border-collapse: collapse; margin: 0 0 7mm 0; font-size: 8pt; }
  table.control th { text-align: left; width: 34%; padding: 1.4mm 2mm; background: #F1F4F7; color: #10243A; font-weight: 600; border-bottom: 0.5pt solid #D5DAE0; }
  table.control td { padding: 1.4mm 2mm; border-bottom: 0.5pt solid #D5DAE0; }
  .body h2 { font-family: 'Manrope', sans-serif; font-weight: bold; font-size: 11.5pt; color: #10243A; margin: 5mm 0 2.5mm 0; padding-bottom: 1.2mm; border-bottom: 0.6pt solid #D5DAE0; page-break-after: avoid; }
  .body h3 { font-family: 'Manrope', sans-serif; font-weight: 600; font-size: 9.8pt; color: #10243A; margin: 3.5mm 0 1.5mm 0; page-break-after: avoid; }
  .body p { margin: 0 0 2.5mm 0; }
  .body ul, .body ol { margin: 0 0 2.5mm 5mm; padding: 0 0 0 3mm; }
  .body li { margin: 0 0 1.2mm 0; }
  .body table { width: 100%; border-collapse: collapse; margin: 1mm 0 3.5mm 0; font-size: 8.2pt; }
  .body tr { page-break-inside: avoid; }
  .body thead { display: table-header-group; }
  .body th { text-align: left; background: #10243A; color: #FFFFFF; font-weight: 600; padding: 1.6mm 2mm; }
  .body td { padding: 1.6mm 2mm; border-bottom: 0.5pt solid #D5DAE0; vertical-align: top; }
  .body strong { font-weight: bold; color: #10243A; }
  .draft-banner { border: 0.8pt solid #9A3412; color: #9A3412; padding: 2.5mm 3mm; margin-bottom: 5mm; font-size: 8pt; }
</style>
</head>
<body>
<header class="page-header">
  <img src="images/logo.png" alt="Whizzonby">
  <div class="doc">{{ $title }}<br>Version {{ $version }} · {{ $status }}</div>
</header>
<footer class="page-footer">{{ $company }} · whizzonby.com · {{ $classification }}</footer>

<main>
  @if ($draft)
    <div class="draft-banner"><strong>Draft for approval.</strong> This document takes effect only when approved by the {{ $approver }} and published.</div>
  @endif
  <p class="eyebrow">{{ $eyebrow }}</p>
  <h1>{{ $title }}</h1>
  <div class="rule"></div>
  <p class="summary">{{ $summary }}</p>

  <table class="control" role="presentation">
    <tr><th scope="row">Organisation</th><td>{{ $company }} (company number {{ $companyNumber }})</td></tr>
    <tr><th scope="row">Document owner</th><td>{{ $owner }}</td></tr>
    <tr><th scope="row">Approved by</th><td>{{ $draft ? 'Awaiting approval: '.$approver : $approver }}</td></tr>
    <tr><th scope="row">Version and status</th><td>{{ $version }} · {{ $status }}</td></tr>
    <tr><th scope="row">Effective date</th><td>{{ $effective }}</td></tr>
    <tr><th scope="row">Next review</th><td>{{ $review }}</td></tr>
    <tr><th scope="row">Classification</th><td>{{ $classification }}</td></tr>
  </table>

  <div class="body">{!! $body !!}</div>
</main>
</body>
</html>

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
  header.page-header .doc { position: absolute; right: 0; top: 2.6mm; width: 120mm; font-size: 7.2pt; line-height: 1.25; color: #4A5563; text-align: right; }
  footer.page-footer { position: fixed; bottom: -13mm; left: 0; right: 0; height: 8mm; border-top: 0.6pt solid #D5DAE0; padding-top: 2mm; font-size: 7.5pt; color: #4A5563; }

  .draft-banner { border: 0.8pt solid #9A3412; color: #9A3412; padding: 2.5mm 3mm; margin-bottom: 5mm; font-size: 8pt; }
  .draft-banner strong { font-weight: bold; }
  .draft-banner ul { margin: 1.5mm 0 0 4mm; padding: 0; }

  .eyebrow { font-size: 7.5pt; letter-spacing: 1.2pt; text-transform: uppercase; color: #176B60; font-weight: 600; margin: 0 0 2mm 0; }
  h1 { font-family: 'Manrope', sans-serif; font-weight: bold; font-size: 21pt; line-height: 1.18; color: #10243A; margin: 0 0 2.5mm 0; }
  .audience { font-size: 10pt; color: #4A5563; margin: 0 0 3mm 0; }
  .meta { font-size: 7.8pt; color: #4A5563; margin: 0 0 4mm 0; }
  .rule { height: 1.4pt; width: 22mm; background: #176B60; margin: 0 0 6mm 0; }

  h2 { font-family: 'Manrope', sans-serif; font-weight: bold; font-size: 11.5pt; color: #10243A; margin: 0 0 2.5mm 0; padding-bottom: 1.5mm; border-bottom: 0.6pt solid #D5DAE0; page-break-after: avoid; }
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
  .contact { background: #F4F6F8; padding: 3.5mm 5mm; page-break-inside: avoid; }
  .contact-line { font-size: 8.6pt; line-height: 1.7; margin: 0; }
  .contact-item { display: inline-block; margin-right: 6mm; }
  .contact-line strong { color: #4A5563; font-weight: 600; }
  .contact table.facts th, .contact table.facts td { border-bottom-color: #E0E4E9; }

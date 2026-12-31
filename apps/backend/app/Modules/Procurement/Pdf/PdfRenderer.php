<?php

namespace App\Modules\Procurement\Pdf;

use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Support\Facades\File;

/**
 * Server-side PDF rendering with Dompdf (ADR-031).
 *
 * Isolation (spec §42 "PDF generation isolation", "SSRF protection"):
 * - Remote resources are disabled: the renderer never makes a network request, whatever the HTML says.
 * - PHP and JavaScript in documents are disabled.
 * - Local file access is confined (chroot) to resources/pdf, which holds only the approved
 *   fonts and logo. Paths outside it are refused.
 * - The HTML comes from a Blade template, and every value in it is escaped. No user-supplied
 *   HTML, URL or path ever reaches the renderer: the input is a data snapshot, not markup.
 */
class PdfRenderer
{
    public function render(string $html, string $title, ?string $watermark = null): string
    {
        $base = resource_path('pdf');
        $cache = storage_path('framework/cache/dompdf');
        File::ensureDirectoryExists($cache);

        $options = new Options;
        $options->setIsRemoteEnabled(false);
        $options->setIsJavascriptEnabled(false);
        $options->setIsPhpEnabled(false);
        $options->setIsHtml5ParserEnabled(true);
        $options->setChroot([$base]);
        $options->setAllowedProtocols(['file://' => ['rules' => []]]);
        $options->setFontDir($cache);
        $options->setFontCache($cache);
        $options->setTempDir($cache);
        $options->setDefaultFont('Inter');
        $options->setDefaultPaperSize('a4');
        $options->setDpi(96);

        $pdf = new Dompdf($options);
        $pdf->setBasePath($base.DIRECTORY_SEPARATOR);
        $pdf->loadHtml($html, 'UTF-8');
        $pdf->setPaper('A4', 'portrait');
        $pdf->addInfo('Title', $title);
        $pdf->addInfo('Author', 'Whizzonby');
        $pdf->addInfo('Creator', 'Whizzonby procurement platform');
        $pdf->render();

        $canvas = $pdf->getCanvas();
        $metrics = $pdf->getFontMetrics();
        $font = $metrics->getFont('Inter', 'normal');
        $bold = $metrics->getFont('Inter', 'bold');
        $w = $canvas->get_width();
        $h = $canvas->get_height();

        // Page numbers in the footer, right aligned to the 18 mm margin. Placeholders are
        // substituted after layout, so the width is measured on a typical single-digit label.
        $label = 'Page 8 of 8';
        $labelWidth = $font !== null ? $metrics->getTextWidth($label, $font, 7.5) : 50.0;
        $canvas->page_text($w - 51.0 - $labelWidth, $h - 38.5, 'Page {PAGE_NUM} of {PAGE_COUNT}', $font, 7.5, [0.29, 0.33, 0.39]);

        if ($watermark !== null && $bold !== null) {
            $canvas->page_script(function (int $pageNumber, int $pageCount, $canvas, $fontMetrics) use ($watermark, $bold, $w, $h) {
                $size = 54;
                $textWidth = $fontMetrics->getTextWidth($watermark, $bold, $size);
                $canvas->set_opacity(0.08, 'Multiply');
                $canvas->text(($w - $textWidth * 0.7071) / 2 - 20, $h / 2 + $textWidth * 0.3535, $watermark, $bold, $size, [0.06, 0.14, 0.23], 0.0, 0.0, -45.0);
                $canvas->set_opacity(1.0, 'Normal');
            });
        }

        return (string) $pdf->output(['compress' => 1]);
    }
}

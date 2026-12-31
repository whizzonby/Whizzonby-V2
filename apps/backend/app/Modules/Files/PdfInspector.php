<?php

namespace App\Modules\Files;

use Illuminate\Validation\ValidationException;

/**
 * Byte-level checks for uploaded or generated PDFs, shared by procurement and commercial
 * documents (moved from Procurement\DocumentStorage in Sprint 5).
 *
 * What it does: decides the type from the bytes (finfo, the %PDF- header and an end-of-file
 * marker), rejects encrypted PDFs and PDFs that declare active content (JavaScript, launch
 * actions, embedded files, rich media, XFA), and flags auto-run actions for a reviewer.
 *
 * What it does NOT do: this is **not malware scanning**. It is a heuristic on raw bytes, and
 * content inside compressed object streams can hide from it. Malware scanning is FileScanner's job.
 */
class PdfInspector
{
    /** Names that make a PDF executable or able to carry other files: always rejected. */
    private const REJECTED_NAMES = ['/JavaScript', '/JS', '/Launch', '/EmbeddedFile', '/RichMedia', '/XFA'];

    /** Names worth a reviewer's attention but common in legitimate documents. */
    private const FLAGGED_NAMES = ['/OpenAction', '/AA', '/SubmitForm', '/ImportData', '/GoToR'];

    /**
     * @return list<string> names that need a reviewer's attention
     *
     * @throws ValidationException when the bytes are not an acceptable PDF
     */
    public function inspect(string $bytes, string $context = 'documents'): array
    {
        $this->assertPdf($bytes);
        foreach (self::REJECTED_NAMES as $name) {
            if ($this->hasName($bytes, $name)) {
                throw ValidationException::withMessages(['file' => "The PDF contains active content ({$name}), which isn't allowed in {$context}. Export a plain PDF without scripts, attachments or interactive forms."]);
            }
        }

        return array_values(array_filter(self::FLAGGED_NAMES, fn (string $name) => $this->hasName($bytes, $name)));
    }

    /**
     * Structural checks only: a real, unencrypted PDF. Used for PDFs the platform renders itself
     * (Dompdf with JavaScript, PHP and remote resources disabled). The active-content name scan is
     * not run on those: it searches the raw bytes, compressed streams included, so a chance byte
     * sequence such as "/JS" could reject an approval at random (found in Sprint 5).
     *
     * @throws ValidationException
     */
    public function assertPdf(string $bytes): void
    {
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes) ?: '';
        if ($mime !== 'application/pdf' || ! str_starts_with($bytes, '%PDF-') || ! str_contains(substr($bytes, -2048), '%%EOF')) {
            throw ValidationException::withMessages(['file' => 'Only PDF documents are accepted. Export the document to PDF and upload it again.']);
        }
        if (preg_match('~/Encrypt\b~', $bytes)) {
            throw ValidationException::withMessages(['file' => 'Password-protected or encrypted PDFs can\'t be reviewed. Upload an unencrypted copy.']);
        }
    }

    /** Best-effort page count for display. Null when it can't be determined from the raw bytes. */
    public function pageCount(string $bytes): ?int
    {
        $count = preg_match_all('~/Type\s*/Page(?![s#A-Za-z])~', $bytes);

        return $count > 0 ? $count : null;
    }

    /** Matches a PDF name token, including hex-escaped forms such as /J#61vaScript. */
    private function hasName(string $bytes, string $name): bool
    {
        $pattern = '';
        // PDF names are case-sensitive: only the hex digits of an escape (#4A or #4a) may vary.
        foreach (str_split(substr($name, 1)) as $ch) {
            $hex = sprintf('%02x', ord($ch));
            $pattern .= '(?:'.preg_quote($ch, '~').'|#['.$hex[0].strtoupper($hex[0]).']['.$hex[1].strtoupper($hex[1]).'])';
        }

        return (bool) preg_match('~/'.$pattern.'(?![A-Za-z0-9#])~', $bytes);
    }
}

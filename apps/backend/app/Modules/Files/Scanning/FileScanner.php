<?php

namespace App\Modules\Files\Scanning;

/**
 * Malware scanning for uploaded files (Sprint 5 §3.5, ADR-039). Bound in AppServiceProvider from
 * config('whizzonby.files.scanner'):
 *
 * - `none` (default here): UnavailableScanner. Every upload stays quarantined until a manual
 *   security review is recorded. Scanning is a production release blocker.
 * - `clamd`: ClamdScanner talks to a ClamAV daemon over TCP or a Unix socket (INSTREAM).
 * - `clamscan`: ClamscanScanner runs the clamscan binary on a temporary copy.
 *
 * Implementations must never throw for scanner problems: they return ScanResult::error() or
 * ::unavailable(), so the caller keeps the file quarantined.
 */
interface FileScanner
{
    public function scan(string $bytes): ScanResult;

    /** True when a real scanning engine is configured (not the unavailable fallback). */
    public function isAvailable(): bool;

    /** Short engine description for the admin UI and review records, e.g. "ClamAV (clamd)". */
    public function name(): string;
}

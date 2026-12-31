<?php

namespace App\Modules\Procurement;

use App\Modules\Audit\AuditLogger;
use App\Modules\Procurement\Jobs\SendProcurementEmail;
use App\Modules\Procurement\Mail\ProcurementMessage;
use App\Modules\Procurement\Models\AccessGrant;
use App\Modules\Procurement\Models\DocumentDownload;
use App\Modules\Procurement\Models\DocumentVersion;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Redeems access grants for restricted documents (spec §16).
 *
 * Every entry point looks the grant up by the hash of the presented token and re-checks it is
 * usable (not revoked or expired, under its download limit, request still approved, version
 * still published, current and security-cleared). Any failure is reported to the caller as
 * "not found", whatever the reason, so the response reveals nothing about whether a token
 * existed. Tokens are never logged or written to the audit trail; audit events use the grant ID.
 *
 * Optional email verification: a 6-digit code (hashed, 10 minutes, 5 attempts, 5 codes per grant)
 * is sent to the approved address. A correct code opens a 30-minute download session bound to
 * the grant; the session secret travels in an HttpOnly cookie set by the website.
 */
class AccessService
{
    public function find(string $token): ?AccessGrant
    {
        $grant = AccessGrant::findByToken($token);

        return $grant !== null && $grant->isUsable() ? $grant : null;
    }

    /** @return array<string,mixed> what the access page may show: no personal data beyond the masked address */
    public function describe(AccessGrant $grant, ?string $session): array
    {
        $v = $grant->version;

        return [
            'document' => [
                'title' => $v->document->title,
                'description' => $v->document->description,
                'version' => $v->version_label,
                'issue_date' => $v->issue_date?->toDateString(),
                'file_type' => $v->fileType(),
                'size_bytes' => $v->size_bytes,
                'page_count' => $v->page_count,
            ],
            'reference' => $grant->request->reference,
            'expires_at' => $grant->expires_at->toIso8601String(),
            'downloads_remaining' => $grant->max_downloads !== null ? max(0, $grant->max_downloads - $grant->download_count) : null,
            'requires_verification' => $grant->requires_email_verification,
            'verified' => $this->sessionValid($grant, $session),
            'recipient_hint' => $this->mask($grant->recipient_email),
        ];
    }

    /** Sends a one-time code to the approved address. Returns false when the code budget is used up. */
    public function sendCode(AccessGrant $grant): bool
    {
        $cfg = (array) config('whizzonby.procurement.access');
        if (! $grant->requires_email_verification || $grant->codes_sent >= (int) $cfg['codes_per_grant']) {
            return false;
        }
        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $grant->forceFill([
            'verification_code_hash' => $this->codeHash($grant, $code),
            'verification_code_expires_at' => now()->addMinutes((int) $cfg['code_ttl_minutes']),
            'verification_attempts' => 0,
            'codes_sent' => $grant->codes_sent + 1,
        ])->save();

        SendProcurementEmail::dispatch("access-code:{$grant->id}:{$grant->codes_sent}", 'document_access_code', $grant->recipient_email,
            new ProcurementMessage(
                subjectLine: 'Your Whizzonby document access code',
                heading: 'Your one-time access code',
                paragraphs: [
                    "Use this code to download \"{$grant->version->document->title}\": {$code}",
                    'The code expires in '.(int) $cfg['code_ttl_minutes'].' minutes and can be used once.',
                    'If you did not try to open this document, someone may have your download link. Please let us know.',
                ],
            ));
        app(AuditLogger::class)->record('procurement_access_grant.code_sent', $grant, 'One-time access code sent to the approved address');

        return true;
    }

    /** Checks a code. On success returns a new session secret for the download cookie. */
    public function verifyCode(AccessGrant $grant, string $code): ?string
    {
        $cfg = (array) config('whizzonby.procurement.access');

        return DB::transaction(function () use ($grant, $code, $cfg) {
            $g = AccessGrant::query()->lockForUpdate()->findOrFail($grant->id);
            if ($g->verification_code_hash === null || $g->verification_code_expires_at?->isPast() !== false
                || $g->verification_attempts >= (int) $cfg['code_max_attempts']) {
                return null;
            }
            $g->verification_attempts++;
            if (! preg_match('/^\d{6}$/', $code) || ! hash_equals($g->verification_code_hash, $this->codeHash($g, $code))) {
                $g->save();

                return null;
            }
            $session = Str::random(64);
            $g->forceFill([
                'verification_code_hash' => null,
                'verification_code_expires_at' => null,
                'session_hash' => hash('sha256', $session),
                'session_expires_at' => now()->addMinutes((int) $cfg['session_minutes']),
            ])->save();
            app(AuditLogger::class)->record('procurement_access_grant.verified', $g, 'Recipient confirmed control of the approved email address');

            return $session;
        });
    }

    public function sessionValid(AccessGrant $grant, ?string $session): bool
    {
        if (! $grant->requires_email_verification) {
            return true;
        }

        return is_string($session) && $grant->session_hash !== null && $grant->session_expires_at?->isFuture() === true
            && hash_equals($grant->session_hash, hash('sha256', $session));
    }

    /**
     * Streams the file and records the download. The count is incremented under a row lock, so a
     * download limit can't be exceeded by parallel requests.
     */
    public function download(AccessGrant $grant, ?string $session): ?StreamedResponse
    {
        if (! $this->sessionValid($grant, $session)) {
            return null;
        }
        $ok = DB::transaction(function () use ($grant) {
            $g = AccessGrant::query()->with(['request', 'version.document'])->lockForUpdate()->findOrFail($grant->id);
            if (! $g->isUsable()) {
                return false;
            }
            $g->forceFill([
                'download_count' => $g->download_count + 1,
                'first_downloaded_at' => $g->first_downloaded_at ?? now(),
                'last_downloaded_at' => now(),
            ])->save();
            DocumentDownload::query()->create([
                'procurement_document_version_id' => $g->procurement_document_version_id,
                'procurement_access_grant_id' => $g->id,
                'channel' => 'grant',
                'downloaded_at' => now(),
            ]);

            return true;
        });

        return $ok ? self::stream($grant->version) : null;
    }

    public static function stream(DocumentVersion $v): StreamedResponse
    {
        return Storage::disk($v->disk)->download($v->path, $v->downloadName(), [
            'Content-Type' => 'application/pdf',
            'Cache-Control' => 'private, no-store, max-age=0',
            'X-Content-Type-Options' => 'nosniff',
            'X-Robots-Tag' => 'noindex, nofollow, noarchive',
            'Referrer-Policy' => 'no-referrer',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
        ]);
    }

    private function codeHash(AccessGrant $grant, string $code): string
    {
        return hash_hmac('sha256', $grant->id.'|'.$code, (string) config('app.key'));
    }

    private function mask(string $email): string
    {
        [$local, $domain] = array_pad(explode('@', $email, 2), 2, '');

        return mb_substr($local, 0, 1).str_repeat('•', max(2, min(6, mb_strlen($local) - 1))).'@'.$domain;
    }
}

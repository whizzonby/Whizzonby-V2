<?php

namespace App\Modules\Procurement\Jobs;

use App\Modules\Audit\AuditLogger;
use App\Modules\Procurement\Mail\ProcurementMessage;
use App\Modules\Procurement\Models\AccessGrant;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Queued, idempotent delivery of one procurement email.
 *
 * - Idempotency: the job claims its key in procurement_mail_log before sending. A retry or a
 *   duplicate dispatch finds the key taken and does nothing. If sending throws, the claim is
 *   released so the retry can send.
 * - The payload is encrypted at rest in the queue (ShouldBeEncrypted): an access email carries a
 *   one-time link, and recipient addresses are personal data.
 * - Access emails re-check the grant immediately before sending, so a grant revoked while the
 *   email was queued is never delivered.
 * - Nothing about the content or recipient is logged.
 */
class SendProcurementEmail implements ShouldBeEncrypted, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 5;

    /** @var list<int> */
    public array $backoff = [60, 300, 900, 3600];

    public function __construct(
        public readonly string $idempotencyKey,
        public readonly string $messageType,
        public readonly string $to,
        public readonly ProcurementMessage $mail,
        public readonly ?int $accessGrantId = null,
    ) {}

    public function handle(): void
    {
        if ($this->accessGrantId !== null) {
            $grant = AccessGrant::query()->with(['request', 'version.document'])->find($this->accessGrantId);
            if ($grant === null || ! $grant->isUsable()) {
                return;
            }
        }

        $claimed = DB::table('procurement_mail_log')->insertOrIgnore([
            'idempotency_key' => mb_substr($this->idempotencyKey, 0, 191),
            'message' => $this->messageType,
            'sent_at' => now(),
        ]);
        if ($claimed === 0) {
            return;
        }

        try {
            Mail::to($this->to)->send($this->mail);
        } catch (Throwable $e) {
            DB::table('procurement_mail_log')->where('idempotency_key', $this->idempotencyKey)->delete();
            throw $e;
        }

        if ($this->accessGrantId !== null) {
            AccessGrant::query()->whereKey($this->accessGrantId)->update(['access_email_sent_at' => now()]);
        }
    }

    public function failed(?Throwable $e): void
    {
        Log::error('Procurement email failed permanently', ['message' => $this->messageType, 'exception' => $e ? $e::class : null]);
        app(AuditLogger::class)->record('procurement.email_failed', null, "A {$this->messageType} email could not be delivered after retries");
    }
}

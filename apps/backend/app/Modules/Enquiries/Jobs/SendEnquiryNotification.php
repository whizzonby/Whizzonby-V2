<?php

namespace App\Modules\Enquiries\Jobs;

use App\Modules\Audit\AuditLogger;
use App\Modules\Enquiries\EnquiryCategory;
use App\Modules\Enquiries\Mail\EnquiryReceived;
use App\Modules\Enquiries\Models\Enquiry;
use App\Modules\Settings\SettingsRegistry;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Emails the internal team about a new enquiry.
 *
 * - The recipient is the *verified* `system.enquiry_notification_email` setting. If none is
 *   verified, nothing is sent: the enquiry still appears in the admin panel.
 * - Idempotent: `internal_notified_at` is checked before sending and set after, and
 *   ShouldBeUnique stops duplicate jobs for the same enquiry from being queued.
 * - Retries with backoff. A permanent failure is logged and audited, never lost silently.
 */
class SendEnquiryNotification implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 5;

    /** @var list<int> */
    public array $backoff = [60, 300, 900, 3600];

    public int $uniqueFor = 3600;

    public function __construct(public readonly int $enquiryId) {}

    public function uniqueId(): string
    {
        return 'enquiry-notify-'.$this->enquiryId;
    }

    public function handle(): void
    {
        $enquiry = Enquiry::query()->find($this->enquiryId);
        if ($enquiry === null || $enquiry->isSpam() || $enquiry->internal_notified_at !== null) {
            return;
        }

        // Procurement enquiries go to the procurement inbox when one is verified (Sprint 4).
        $recipient = ($enquiry->category === EnquiryCategory::Procurement ? SettingsRegistry::verifiedValue('system', 'procurement_notification_email') : null)
            ?? SettingsRegistry::verifiedValue('system', 'enquiry_notification_email');
        if (! is_string($recipient) || ! filter_var($recipient, FILTER_VALIDATE_EMAIL)) {
            Log::notice('Enquiry notification not sent: no verified notification recipient configured', ['reference' => $enquiry->reference]);

            return;
        }

        Mail::to($recipient)->send(new EnquiryReceived($enquiry));

        $enquiry->forceFill(['internal_notified_at' => now()])->saveQuietly();
    }

    public function failed(?Throwable $e): void
    {
        $enquiry = Enquiry::query()->find($this->enquiryId);
        Log::error('Enquiry notification failed permanently', ['enquiry_id' => $this->enquiryId, 'exception' => $e ? $e::class : null]);
        app(AuditLogger::class)->record('enquiry.notification_failed', $enquiry, 'Internal enquiry notification could not be delivered after retries');
    }
}

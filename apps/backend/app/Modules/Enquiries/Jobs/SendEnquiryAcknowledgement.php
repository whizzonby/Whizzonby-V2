<?php

namespace App\Modules\Enquiries\Jobs;

use App\Modules\Audit\AuditLogger;
use App\Modules\Enquiries\Mail\EnquiryAcknowledgement;
use App\Modules\Enquiries\Models\Enquiry;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Sends the enquirer a short acknowledgement with their reference. It promises no response time.
 * Idempotent through `acknowledged_at` and ShouldBeUnique. Spam never receives one.
 */
class SendEnquiryAcknowledgement implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 5;

    /** @var list<int> */
    public array $backoff = [60, 300, 900, 3600];

    public int $uniqueFor = 3600;

    public function __construct(public readonly int $enquiryId) {}

    public function uniqueId(): string
    {
        return 'enquiry-ack-'.$this->enquiryId;
    }

    public function handle(): void
    {
        $enquiry = Enquiry::query()->find($this->enquiryId);
        if ($enquiry === null || $enquiry->isSpam() || $enquiry->acknowledged_at !== null) {
            return;
        }

        Mail::to($enquiry->email, $enquiry->full_name)->send(new EnquiryAcknowledgement($enquiry));

        $enquiry->forceFill(['acknowledged_at' => now()])->saveQuietly();
    }

    public function failed(?Throwable $e): void
    {
        $enquiry = Enquiry::query()->find($this->enquiryId);
        Log::error('Enquiry acknowledgement failed permanently', ['enquiry_id' => $this->enquiryId, 'exception' => $e ? $e::class : null]);
        app(AuditLogger::class)->record('enquiry.acknowledgement_failed', $enquiry, 'Acknowledgement email could not be delivered after retries');
    }
}

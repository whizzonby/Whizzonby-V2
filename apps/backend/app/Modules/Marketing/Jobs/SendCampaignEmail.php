<?php

namespace App\Modules\Marketing\Jobs;

use App\Modules\Marketing\Audience;
use App\Modules\Marketing\EmailWorkflow;
use App\Modules\Marketing\Mail\CampaignMail;
use App\Modules\Marketing\Models\EmailCampaignRecipient;
use App\Modules\Marketing\Newsletter;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Sends one campaign message (ADR-049). Idempotent: only a recipient still "queued" is sent, the row
 * is locked while sending, and eligibility (status and suppression) is rechecked immediately before
 * the send. A successful hand-off is recorded as "accepted" (by the mail provider), never as
 * delivered; delivery, bounces and complaints come from provider notifications.
 */
class SendCampaignEmail implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [60, 300, 900];

    public function __construct(public readonly int $recipientId) {}

    public function uniqueId(): string
    {
        return 'campaign-recipient-'.$this->recipientId;
    }

    public function handle(Audience $audience, EmailWorkflow $workflow, Newsletter $newsletter): void
    {
        $r = DB::transaction(function () use ($audience) {
            /** @var EmailCampaignRecipient|null $r */
            $r = EmailCampaignRecipient::query()->lockForUpdate()->with(['campaign', 'subscriber'])->find($this->recipientId);
            if ($r === null || $r->status !== 'queued') {
                return null;
            }
            $reason = $r->subscriber === null ? 'Subscriber no longer exists' : $audience->stillEligible($r->subscriber);
            if ($reason !== null) {
                $r->forceFill(['status' => 'skipped', 'skip_reason' => $reason])->save();

                return null;
            }
            $r->forceFill(['attempts' => $r->attempts + 1])->save();

            return $r;
        });
        if ($r === null) {
            $this->finish($workflow);

            return;
        }
        $s = $r->subscriber;
        $sent = Mail::mailer($newsletter->mailer('marketing'))->to($s->email)
            ->send(new CampaignMail($r->campaign, $workflow->articles($r->campaign), $s->manage_token, $s->first_name));
        $messageId = $sent?->getMessageId();
        $r->forceFill(['status' => 'accepted', 'accepted_at' => now(), 'provider_message_id' => $messageId ? trim($messageId, '<>') : null])->save();
        $this->finish($workflow);
    }

    public function failed(?Throwable $e): void
    {
        EmailCampaignRecipient::query()->whereKey($this->recipientId)->where('status', 'queued')
            ->update(['status' => 'failed', 'skip_reason' => mb_substr('Send failed: '.($e?->getMessage() ?? 'unknown'), 0, 120)]);
    }

    private function finish(EmailWorkflow $workflow): void
    {
        $c = EmailCampaignRecipient::query()->find($this->recipientId)?->campaign;
        if ($c !== null) {
            $workflow->finishIfDone($c);
        }
    }
}

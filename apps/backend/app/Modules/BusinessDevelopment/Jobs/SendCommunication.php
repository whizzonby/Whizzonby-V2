<?php

namespace App\Modules\BusinessDevelopment\Jobs;

use App\Modules\BusinessDevelopment\Enums\CommunicationStatus;
use App\Modules\BusinessDevelopment\Mail\CommunicationMail;
use App\Modules\BusinessDevelopment\Models\Communication;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Delivers one reviewed outgoing email (spec §19).
 *
 * - Idempotent: the row is locked and must still be Queued with no transport recorded, so a
 *   retry or duplicate dispatch can't send twice.
 * - Re-checks the contact immediately before sending (a do-not-contact or suppression recorded
 *   while it was queued stops it).
 * - Honest status: with the log or array mailer (development and tests) the message is written
 *   to the log and stays "Queued", transport "log"; it is never shown as sent or delivered. With
 *   a real transport (e.g. SES) "Sent" means the mail service accepted it, not that it arrived.
 */
class SendCommunication implements ShouldBeEncrypted, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [60, 600];

    public function __construct(public readonly int $communicationId) {}

    public function handle(): void
    {
        DB::transaction(function () {
            /** @var ?Communication $c */
            $c = Communication::query()->with('contact')->lockForUpdate()->find($this->communicationId);
            if ($c === null || $c->status !== CommunicationStatus::Queued || $c->mail_transport !== null) {
                return;
            }
            if ($c->contact === null || ! $c->contact->mayBeContacted() || blank($c->contact->email)) {
                $c->forceFill(['status' => CommunicationStatus::Failed, 'failure_reason' => 'Not sent: the contact must not be contacted or has no email address.'])->save();

                return;
            }
            $transport = (string) config('mail.default');
            try {
                Mail::to($c->contact->email)->send(new CommunicationMail($c->subject, (string) $c->body));
            } catch (Throwable $e) {
                $c->forceFill(['status' => CommunicationStatus::Failed, 'failure_reason' => 'The mail service rejected the message ('.$e::class.').'])->save();

                return;
            }
            $local = in_array($transport, ['log', 'array'], true);
            $c->forceFill([
                'status' => $local ? CommunicationStatus::Queued : CommunicationStatus::Sent,
                'mail_transport' => $local ? 'log' : $transport,
                'from_address' => (string) config('mail.from.address'),
            ])->save();
        });
    }
}

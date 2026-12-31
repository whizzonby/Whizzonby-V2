<?php

namespace App\Modules\Notifications\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Email copy of an internal notification, sent only to the staff member's own address when they
 * opted in. Contains a title, a short description and a link; no record contents.
 */
class InternalNotificationMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(public readonly string $titleLine, public readonly ?string $bodyLine, public readonly ?string $url) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: '[Whizzonby admin] '.$this->titleLine);
    }

    public function content(): Content
    {
        return new Content(view: 'mail.internal-notification', text: 'mail.internal-notification-text');
    }
}

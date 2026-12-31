<?php

namespace App\Modules\BusinessDevelopment\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** A reviewed business email, sent as plain text exactly as the reviewer saw it. */
class CommunicationMail extends Mailable
{
    public function __construct(public readonly string $subjectLine, public readonly string $bodyText) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->subjectLine);
    }

    public function content(): Content
    {
        return new Content(text: 'mail.communication-text');
    }
}

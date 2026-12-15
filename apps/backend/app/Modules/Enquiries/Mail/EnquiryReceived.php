<?php

namespace App\Modules\Enquiries\Mail;

use App\Modules\Enquiries\Models\Enquiry;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Internal notification. Submitted text is rendered with Blade escaping only, never as HTML.
 * The admin link requires sign-in and MFA to open.
 */
class EnquiryReceived extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public readonly Enquiry $enquiry) {}

    public function envelope(): Envelope
    {
        // The reference and category are system-controlled values: no user text in the subject.
        return new Envelope(
            subject: "New website enquiry {$this->enquiry->reference}: {$this->enquiry->category->label()}",
            replyTo: [$this->enquiry->email],
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'mail.enquiry-received',
            text: 'mail.enquiry-received-text',
            with: [
                'e' => $this->enquiry,
                'adminUrl' => rtrim((string) config('app.url'), '/').'/'.trim((string) config('whizzonby.admin.path'), '/').'/enquiries/'.$this->enquiry->id,
            ],
        );
    }
}

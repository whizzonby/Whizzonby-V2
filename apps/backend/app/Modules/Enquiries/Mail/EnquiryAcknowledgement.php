<?php

namespace App\Modules\Enquiries\Mail;

use App\Modules\Enquiries\EnquiryCategory;
use App\Modules\Enquiries\Models\Enquiry;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Acknowledgement to the enquirer. It deliberately repeats none of their message (in case the
 * address was mistyped) and makes no promise about response times.
 */
class EnquiryAcknowledgement extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public readonly Enquiry $enquiry) {}

    public function envelope(): Envelope
    {
        $kind = $this->enquiry->category === EnquiryCategory::Procurement ? 'procurement enquiry' : 'enquiry';

        return new Envelope(subject: "We've received your {$kind} ({$this->enquiry->reference})");
    }

    public function content(): Content
    {
        return new Content(
            view: 'mail.enquiry-acknowledgement',
            text: 'mail.enquiry-acknowledgement-text',
            with: ['e' => $this->enquiry],
        );
    }
}

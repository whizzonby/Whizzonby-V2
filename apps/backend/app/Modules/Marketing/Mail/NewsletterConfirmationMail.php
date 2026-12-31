<?php

namespace App\Modules\Marketing\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Double opt-in confirmation (transactional stream). The token is in the link only, never logged. */
class NewsletterConfirmationMail extends Mailable implements ShouldQueue
{
    use Queueable;

    public function __construct(private readonly string $token, private readonly ?string $firstName) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Confirm your Whizzonby Insights subscription');
    }

    public function content(): Content
    {
        return new Content(view: 'mail.marketing.newsletter-confirmation', text: 'mail.marketing.newsletter-confirmation-text', with: [
            'confirmUrl' => rtrim((string) config('whizzonby.frontend_url'), '/').'/newsletter/confirm?token='.$this->token,
            'firstName' => $this->firstName,
            'days' => (int) config('whizzonby.marketing.confirm_token_days', 7),
        ]);
    }
}

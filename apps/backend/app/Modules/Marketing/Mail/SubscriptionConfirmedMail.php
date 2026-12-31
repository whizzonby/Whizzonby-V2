<?php

namespace App\Modules\Marketing\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Confirms the subscription and gives the preference and unsubscribe links (transactional stream). */
class SubscriptionConfirmedMail extends Mailable implements ShouldQueue
{
    use Queueable;

    public function __construct(private readonly string $manageToken, private readonly ?string $firstName) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'You’re subscribed to Whizzonby Insights');
    }

    public function content(): Content
    {
        $site = rtrim((string) config('whizzonby.frontend_url'), '/');

        return new Content(view: 'mail.marketing.subscription-confirmed', text: 'mail.marketing.subscription-confirmed-text', with: [
            'preferencesUrl' => $site.'/newsletter/preferences?token='.$this->manageToken,
            'unsubscribeUrl' => $site.'/newsletter/unsubscribe?token='.$this->manageToken,
            'firstName' => $this->firstName,
        ]);
    }
}

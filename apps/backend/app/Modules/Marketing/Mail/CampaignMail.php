<?php

namespace App\Modules\Marketing\Mail;

use App\Modules\Marketing\EmailContent;
use App\Modules\Marketing\Models\EmailCampaign;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Mail\Mailables\Headers;

/**
 * A marketing email to one recipient (marketing stream). Carries RFC 8058 one-click unsubscribe
 * headers and a visible unsubscribe link. No tracking pixel, no link rewriting (spec §30).
 * Not queued itself: the SendCampaignEmail job owns retries and idempotency.
 */
class CampaignMail extends Mailable
{
    use Queueable;

    /** @param list<array<string,mixed>> $articles */
    public function __construct(
        public readonly EmailCampaign $campaign,
        private readonly array $articles,
        private readonly ?string $manageToken,
        private readonly ?string $firstName,
        private readonly bool $isTest = false,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            from: new Address((string) config('whizzonby.marketing.from_address'), $this->campaign->sender_name),
            replyTo: $this->campaign->reply_to ? [new Address($this->campaign->reply_to)] : [],
            subject: ($this->isTest ? '[TEST] ' : '').$this->campaign->subject,
        );
    }

    public function headers(): Headers
    {
        if ($this->manageToken === null) {
            return new Headers;
        }
        $api = rtrim((string) config('app.url'), '/');

        return new Headers(text: [
            'List-Unsubscribe' => '<'.$api.'/api/v1/newsletter/unsubscribe/'.$this->manageToken.'>, <'.$this->unsubscribeUrl().'>',
            'List-Unsubscribe-Post' => 'List-Unsubscribe=One-Click',
        ]);
    }

    public function content(): Content
    {
        $site = rtrim((string) config('whizzonby.frontend_url'), '/');
        $labels = ['insights_digest' => 'Engineering insights', 'announcement' => 'Company news', 'featured_article' => 'Featured article',
            'partnership_update' => 'Technology partnerships'];

        return new Content(view: 'mail.marketing.campaign', text: 'mail.marketing.campaign-text', with: [
            'subject' => $this->campaign->subject,
            'preheader' => $this->campaign->preview_text,
            'eyebrow' => $labels[$this->campaign->template] ?? null,
            'template' => array_key_exists($this->campaign->template, EmailContent::TEMPLATES) ? $this->campaign->template : 'announcement',
            'content' => EmailContent::normalise($this->campaign->content),
            'articles' => $this->articles,
            'firstName' => $this->firstName,
            'site' => $site,
            'unsubscribeUrl' => $this->unsubscribeUrl(),
            'preferencesUrl' => $this->manageToken ? $site.'/newsletter/preferences?token='.$this->manageToken : $site.'/newsletter',
        ]);
    }

    private function unsubscribeUrl(): string
    {
        $site = rtrim((string) config('whizzonby.frontend_url'), '/');

        return $this->manageToken ? $site.'/newsletter/unsubscribe?token='.$this->manageToken : $site.'/newsletter';
    }
}

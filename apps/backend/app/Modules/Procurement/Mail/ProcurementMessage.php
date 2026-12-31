<?php

namespace App\Modules\Procurement\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Mail\Mailables\Headers;

/**
 * One procurement email, rendered from the shared HTML and plain-text templates
 * (resources/views/mail/procurement*.blade.php). Every value is escaped in the HTML version; the
 * content is composed by ProcurementMessages, which decides what may be included.
 */
class ProcurementMessage extends Mailable
{
    use Queueable;

    /**
     * @param  list<string>  $paragraphs
     * @param  array<string,string>  $facts
     * @param  array{label:string,url:string}|null  $action
     */
    public function __construct(
        public readonly string $subjectLine,
        public readonly string $heading,
        public readonly array $paragraphs,
        public readonly array $facts = [],
        public readonly ?array $action = null,
        public readonly ?string $footnote = null,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->subjectLine);
    }

    /** Access links must never leak through referrers or be followed by mail scanners into an index. */
    public function headers(): Headers
    {
        return new Headers(text: ['X-Auto-Response-Suppress' => 'All']);
    }

    public function content(): Content
    {
        return new Content(
            view: 'mail.procurement',
            text: 'mail.procurement-text',
            with: [
                'heading' => $this->heading,
                'paragraphs' => $this->paragraphs,
                'facts' => $this->facts,
                'action' => $this->action,
                'footnote' => $this->footnote,
            ],
        );
    }
}

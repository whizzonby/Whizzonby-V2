<?php

namespace App\Modules\Marketing\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * A subscriber confirmed (double opt-in) or withdrew newsletter consent. The CRM listens and updates
 * a contact with the same address, never weakening an existing restriction (ADR-049).
 */
class NewsletterConsentChanged
{
    use Dispatchable;

    public function __construct(public readonly string $email, public readonly bool $consented, public readonly string $source) {}
}

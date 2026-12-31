<?php

namespace App\Modules\BusinessDevelopment\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * An address was added to (or strengthened in) the shared suppression list. Listeners in other
 * modules (newsletter) reflect it; the email is passed in memory only and never stored by the event.
 */
class MarketingSuppressed
{
    use Dispatchable;

    public function __construct(public readonly string $email, public readonly string $scope, public readonly string $reason) {}
}

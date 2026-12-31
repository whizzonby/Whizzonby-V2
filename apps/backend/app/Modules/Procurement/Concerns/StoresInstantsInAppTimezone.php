<?php

namespace App\Modules\Procurement\Concerns;

use DateTimeInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Converts every datetime to the application timezone (UTC) before it is written (spec §32).
 *
 * Eloquent serialises a Carbon instance with its own wall-clock time and no offset, so a
 * deadline entered as "12:00 America/New_York" would otherwise be stored as 12:00 UTC: four or
 * five hours wrong. The buyer's timezone is kept separately and used only for display.
 *
 * @mixin Model
 */
trait StoresInstantsInAppTimezone
{
    public function fromDateTime(mixed $value): ?string
    {
        if ($value instanceof DateTimeInterface) {
            $value = Carbon::instance($value)->setTimezone((string) config('app.timezone'));
        }

        return parent::fromDateTime($value);
    }
}

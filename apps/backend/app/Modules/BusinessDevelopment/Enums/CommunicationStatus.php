<?php

namespace App\Modules\BusinessDevelopment\Enums;

/** Lifecycle of a communication. A logged email is never "Sent" (spec §19). */
enum CommunicationStatus: string
{
    use HasOptions;

    case Draft = 'draft';
    case Recorded = 'recorded';
    case Queued = 'queued';
    case Sent = 'sent';
    case Failed = 'failed';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Draft',
            self::Recorded => 'Recorded',
            self::Queued => 'Queued',
            self::Sent => 'Sent',
            self::Failed => 'Failed delivery',
        };
    }

    /** Filament badge colour. The label always carries the meaning; colour is secondary. */
    public function color(): string
    {
        return match ($this) {
            self::Draft => 'gray',
            self::Recorded => 'info',
            self::Queued => 'warning',
            self::Sent => 'success',
            self::Failed => 'danger',
        };
    }
}

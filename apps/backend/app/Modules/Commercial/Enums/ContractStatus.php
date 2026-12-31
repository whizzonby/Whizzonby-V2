<?php

namespace App\Modules\Commercial\Enums;

/** Contract register lifecycle (spec §28). Executed needs evidence. */
enum ContractStatus: string
{
    use HasOptions;

    case Draft = 'draft';
    case AwaitingSignature = 'awaiting_signature';
    case Executed = 'executed';
    case Active = 'active';
    case Completed = 'completed';
    case Expired = 'expired';
    case Terminated = 'terminated';
    case Archived = 'archived';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Draft',
            self::AwaitingSignature => 'Awaiting signature',
            self::Executed => 'Executed',
            self::Active => 'Active',
            self::Completed => 'Completed',
            self::Expired => 'Expired',
            self::Terminated => 'Terminated',
            self::Archived => 'Archived',
        };
    }

    /** Filament badge colour. The label always carries the meaning; colour is secondary. */
    public function color(): string
    {
        return match ($this) {
            self::Draft => 'gray',
            self::AwaitingSignature => 'warning',
            self::Executed => 'success',
            self::Active => 'success',
            self::Completed => 'gray',
            self::Expired => 'gray',
            self::Terminated => 'danger',
            self::Archived => 'gray',
        };
    }
}

<?php

namespace App\Modules\Procurement\Enums;

/** Issuer-side state of a credential. */
enum CredentialStatus: string
{
    use HasOptions;

    case Active = 'active';
    case Revoked = 'revoked';
    case Withdrawn = 'withdrawn';

    public function label(): string
    {
        return match ($this) {
            self::Active => 'Active',
            self::Revoked => 'Revoked by issuer',
            self::Withdrawn => 'Withdrawn',
        };
    }
}

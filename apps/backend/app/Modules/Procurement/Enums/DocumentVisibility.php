<?php

namespace App\Modules\Procurement\Enums;

/** Who can obtain a document's file (spec §12). Independent of its lifecycle status. */
enum DocumentVisibility: string
{
    use HasOptions;

    case Public = 'public';
    case OnRequest = 'on_request';
    case Internal = 'internal';

    public function label(): string
    {
        return match ($this) {
            self::Public => 'Public download',
            self::OnRequest => 'Available on request',
            self::Internal => 'Internal only',
        };
    }
}

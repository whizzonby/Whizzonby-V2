<?php

namespace App\Modules\Procurement\Enums;

/** Shared helpers for the procurement enums: label lists for forms and filters. */
trait HasOptions
{
    /** @return array<string,string> */
    public static function options(): array
    {
        $out = [];
        foreach (self::cases() as $case) {
            $out[$case->value] = $case->label();
        }

        return $out;
    }
}

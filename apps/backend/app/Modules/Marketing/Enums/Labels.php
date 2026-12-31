<?php

namespace App\Modules\Marketing\Enums;

/** Shared helper for the marketing enums: label lists for forms and filters. */
trait Labels
{
    /** @return array<string,string> */
    public static function options(): array
    {
        $out = [];
        foreach (self::cases() as $c) {
            $out[$c->value] = $c->label();
        }

        return $out;
    }
}

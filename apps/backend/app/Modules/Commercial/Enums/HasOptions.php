<?php

namespace App\Modules\Commercial\Enums;

/** Label lists for forms and filters. */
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

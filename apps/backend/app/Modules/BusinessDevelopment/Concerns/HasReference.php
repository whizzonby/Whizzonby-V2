<?php

namespace App\Modules\BusinessDevelopment\Concerns;

use Illuminate\Database\Eloquent\Model;

/**
 * Human-friendly unique references such as "LD-7K3QX9MZ". Unambiguous alphabet (no 0/O, 1/I),
 * 8 random characters (32^8 ≈ 10^12), checked against the table and backed by a unique index.
 * The using model defines `public const REFERENCE_PREFIX = 'LD';`.
 *
 * @mixin Model
 */
trait HasReference
{
    public static function bootHasReference(): void
    {
        static::creating(function (self $model) {
            $model->reference ??= self::newReference();
        });
    }

    public static function newReference(): string
    {
        $alphabet = '23456789ABCDEFGHJKLMNPQRSTUVWXYZ';
        do {
            $ref = static::REFERENCE_PREFIX.'-';
            for ($i = 0; $i < 8; $i++) {
                $ref .= $alphabet[random_int(0, strlen($alphabet) - 1)];
            }
        } while (static::query()->where('reference', $ref)->exists());

        return $ref;
    }
}

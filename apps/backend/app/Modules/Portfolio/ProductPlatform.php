<?php

namespace App\Modules\Portfolio;

/** Supported platforms. */
enum ProductPlatform: string
{
    case Web = 'web';
    case Ios = 'ios';
    case Android = 'android';
    case Desktop = 'desktop';
    case Api = 'api';

    public function label(): string
    {
        return match ($this) {
            self::Web => 'Web',
            self::Ios => 'iOS',
            self::Android => 'Android',
            self::Desktop => 'Desktop',
            self::Api => 'API',
        };
    }

    /** @return array<string,string> */
    public static function options(): array
    {
        return array_combine(
            array_map(fn (self $c) => $c->value, self::cases()),
            array_map(fn (self $c) => $c->label(), self::cases()),
        );
    }
}

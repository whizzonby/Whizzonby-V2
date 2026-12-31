<?php

namespace App\Modules\BusinessDevelopment;

/**
 * Normalisation used for duplicate detection (spec §10). Only exact matches on these keys are
 * treated as likely duplicates; similar names are shown as hints, never merged automatically.
 */
final class Normalise
{
    public static function email(?string $email): ?string
    {
        $email = mb_strtolower(trim((string) $email));

        return $email === '' || ! str_contains($email, '@') ? null : $email;
    }

    /** "https://www.Example.co.uk/about" → "example.co.uk". */
    public static function domain(?string $url): ?string
    {
        $url = trim((string) $url);
        if ($url === '') {
            return null;
        }
        if (! preg_match('~^[a-z][a-z0-9+.-]*://~i', $url)) {
            $url = 'https://'.$url;
        }
        $host = parse_url($url, PHP_URL_HOST);
        if (! is_string($host) || $host === '') {
            return null;
        }
        $host = mb_strtolower($host);

        return preg_replace('/^www\./', '', $host) ?: null;
    }

    /** Domain of an email address, ignoring free webmail providers (they don't identify an organisation). */
    public static function emailDomain(?string $email): ?string
    {
        $email = self::email($email);
        if ($email === null) {
            return null;
        }
        $domain = substr($email, strrpos($email, '@') + 1);

        return in_array($domain, self::WEBMAIL, true) ? null : $domain;
    }

    public static function registration(?string $number): ?string
    {
        $key = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) $number) ?? '');

        return $key === '' ? null : $key;
    }

    /** "The Example Council Ltd." → "example council". For hints only. */
    public static function name(?string $name): string
    {
        $n = mb_strtolower(trim((string) $name));
        $n = preg_replace('/[^\p{L}\p{N} ]+/u', ' ', $n) ?? '';
        $n = preg_replace('/\b(the|ltd|limited|plc|llp|llc|inc|co|company|cic|group)\b/u', ' ', $n) ?? '';

        return trim(preg_replace('/\s+/', ' ', $n) ?? '');
    }

    private const WEBMAIL = ['gmail.com', 'googlemail.com', 'outlook.com', 'hotmail.com', 'hotmail.co.uk', 'live.com', 'yahoo.com',
        'yahoo.co.uk', 'icloud.com', 'me.com', 'aol.com', 'proton.me', 'protonmail.com', 'gmx.com', 'mail.com'];
}

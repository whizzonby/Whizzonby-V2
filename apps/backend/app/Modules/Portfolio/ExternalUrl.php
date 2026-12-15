<?php

namespace App\Modules\Portfolio;

/**
 * Validation for external links shown on portfolio pages (spec §29: validate URLs, restrict
 * schemes, no executable or redirecting URLs).
 *
 * Accepted: absolute `https://` URLs with a real host, no user:password part, no control
 * characters. App Store and Google Play links must point at the official stores.
 */
final class ExternalUrl
{
    public const APP_STORE_HOSTS = ['apps.apple.com'];

    public const PLAY_STORE_HOSTS = ['play.google.com'];

    /** @param list<string>|null $allowedHosts */
    public static function isSafe(?string $url, ?array $allowedHosts = null): bool
    {
        if ($url === null || $url === '' || strlen($url) > 2048 || preg_match('/[\x00-\x20\x7F]/', $url)) {
            return false;
        }
        $parts = parse_url($url);
        if ($parts === false || ($parts['scheme'] ?? '') !== 'https' || empty($parts['host'])
            || isset($parts['user']) || isset($parts['pass'])) {
            return false;
        }
        $host = strtolower($parts['host']);
        if (! str_contains($host, '.') || filter_var($host, FILTER_VALIDATE_IP) !== false) {
            return false;
        }

        return $allowedHosts === null || in_array($host, $allowedHosts, true);
    }

    /**
     * Laravel validation rule closure for forms.
     *
     * @param  list<string>|null  $allowedHosts
     */
    public static function rule(?array $allowedHosts = null): \Closure
    {
        return function (string $attribute, mixed $value, \Closure $fail) use ($allowedHosts) {
            if ($value === null || $value === '') {
                return;
            }
            if (! is_string($value) || ! self::isSafe($value, $allowedHosts)) {
                $fail($allowedHosts
                    ? 'Enter an https:// link to '.implode(' or ', $allowedHosts).'.'
                    : 'Enter a full https:// address (no IP addresses or embedded credentials).');
            }
        };
    }
}

<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Determines the visitor's IP for rate limiting and abuse prevention on public API routes.
 *
 * The browser talks to Next.js, which then calls this API, so the socket IP is the Next.js
 * server. Next.js forwards the visitor IP in X-Client-IP together with X-Internal-Token. The
 * header is trusted only when the token matches (constant-time comparison). Otherwise the
 * normal request IP is used, so a direct caller can't spoof another visitor's IP.
 */
class ResolveClientIp
{
    public const ATTRIBUTE = 'client_ip';

    public function handle(Request $request, Closure $next): Response
    {
        $request->attributes->set(self::ATTRIBUTE, self::fromRequest($request));

        return $next($request);
    }

    /** True only for requests from the Next.js server (valid shared internal token). */
    public static function hasInternalToken(Request $request): bool
    {
        $token = (string) config('whizzonby.internal_api_token', '');
        $sent = (string) $request->headers->get('X-Internal-Token', '');

        return $token !== '' && $sent !== '' && hash_equals($token, $sent);
    }

    public static function fromRequest(Request $request): string
    {
        $token = (string) config('whizzonby.internal_api_token', '');
        $sent = (string) $request->headers->get('X-Internal-Token', '');
        $claimed = (string) $request->headers->get('X-Client-IP', '');

        if ($token !== '' && $sent !== '' && hash_equals($token, $sent) && filter_var($claimed, FILTER_VALIDATE_IP)) {
            return $claimed;
        }

        return (string) $request->ip();
    }

    /** Keyed hash of the client IP. The raw IP is never stored. */
    public static function hash(string $ip): string
    {
        return hash_hmac('sha256', $ip, 'enquiry-ip|'.config('app.key'));
    }
}

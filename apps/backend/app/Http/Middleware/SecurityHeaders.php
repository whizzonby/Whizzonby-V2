<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Baseline HTTP security headers for every Laravel response (API and admin).
 *
 * API responses get a deny-all CSP because they never render HTML. The Filament panel gets
 * a CSP that allows Livewire and Alpine; Alpine needs 'unsafe-eval' to evaluate expressions.
 * That risk is accepted and recorded in docs/security/SECURITY_BASELINE.md.
 * The public website (Next.js) sets its own headers. See apps/web/next.config.ts.
 *
 * These are a baseline: a stricter value set by a controller (for example Referrer-Policy:
 * no-referrer and a sandboxed CSP on restricted document downloads, Sprint 4) is kept.
 */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $headers = $response->headers;
        $headers->set('X-Content-Type-Options', 'nosniff');
        if ($headers->get('Referrer-Policy') !== 'no-referrer') {
            $headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        }
        $headers->set('X-Frame-Options', 'DENY');
        $headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), payment=(), usb=()');
        $headers->set('Cross-Origin-Opener-Policy', 'same-origin');
        $headers->remove('X-Powered-By');

        if ($request->isSecure()) {
            $headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        if ($request->is('api/*')) {
            $csp = (string) $headers->get('Content-Security-Policy', '');
            $headers->set('Content-Security-Policy', str_starts_with($csp, "default-src 'none'")
                ? $csp.(str_contains($csp, 'frame-ancestors') ? '' : "; frame-ancestors 'none'")
                : "default-src 'none'; frame-ancestors 'none'");
            $headers->set('Cache-Control', $headers->get('Cache-Control') ?: 'no-store');
        } elseif (! $headers->has('Content-Security-Policy')) {
            $headers->set('Content-Security-Policy', implode('; ', [
                "default-src 'self'",
                "script-src 'self' 'unsafe-inline' 'unsafe-eval'",
                "style-src 'self' 'unsafe-inline'",
                "img-src 'self' data: blob:",
                "font-src 'self' data:",
                "connect-src 'self'",
                "frame-ancestors 'none'",
                "form-action 'self'",
                "base-uri 'self'",
                "object-src 'none'",
            ]));
        }

        if ($request->is(config('whizzonby.admin.path').'*')) {
            if (! str_contains((string) $headers->get('X-Robots-Tag', ''), 'noindex')) {
                $headers->set('X-Robots-Tag', 'noindex, nofollow');
            }
            $headers->set('Cache-Control', 'no-store, private');
        }

        return $response;
    }
}

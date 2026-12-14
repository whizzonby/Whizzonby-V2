<?php

return [
    /*
    | Public website origin. Used for CSP, canonical URLs and the admin "view site" link.
    */
    'frontend_url' => env('FRONTEND_URL', 'http://localhost:3000'),

    'admin' => [
        'path' => env('ADMIN_PATH', 'admin'),
        // MFA is mandatory for administrators. It can only be turned off in local development.
        'require_mfa' => (bool) env('ADMIN_REQUIRE_MFA', true),
        // Idle timeout in minutes for administrative sessions.
        'session_idle_minutes' => (int) env('SESSION_LIFETIME', 60),
    ],

    'audit' => [
        'retention_days' => (int) env('AUDIT_LOG_RETENTION_DAYS', 730),
    ],

    'rate_limits' => [
        'public_api_per_minute' => (int) env('RATE_LIMIT_PUBLIC_API', 120),
        'login_per_minute' => (int) env('RATE_LIMIT_LOGIN', 5),
    ],
];

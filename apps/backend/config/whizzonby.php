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

    /*
    | Shared secret between the Next.js server and this API. When it matches, the API trusts the
    | X-Client-IP header (the visitor's IP as seen by Next.js) for rate limiting and abuse
    | prevention. Without it, the socket IP is used. Must be set to a long random value in
    | every shared environment.
    */
    'internal_api_token' => env('INTERNAL_API_TOKEN'),

    /* Password for DevelopmentSeeder accounts. Local development only; empty = generate one per run. */
    'dev_seed_password' => env('DEV_SEED_PASSWORD'),

    /*
    | Frontend cache revalidation: the API notifies Next.js when published content changes.
    */
    'frontend_revalidate' => [
        'url' => env('FRONTEND_INTERNAL_URL'),
        'secret' => env('FRONTEND_REVALIDATE_SECRET'),
    ],

    'enquiries' => [
        // Version identifier of the privacy notice shown with the form, stored with each enquiry.
        // Production launch is blocked until this refers to an approved notice (docs/content/LEGAL_REVIEW_CHECKLIST.md).
        'privacy_notice_version' => env('ENQUIRY_PRIVACY_NOTICE_VERSION', 'draft-2026-12'),
        'send_acknowledgement' => (bool) env('ENQUIRY_SEND_ACKNOWLEDGEMENT', true),
        'min_fill_seconds' => (int) env('ENQUIRY_MIN_FILL_SECONDS', 3),
        'duplicate_window_minutes' => (int) env('ENQUIRY_DUPLICATE_WINDOW_MINUTES', 10),
        'ip_hash_retention_days' => (int) env('ENQUIRY_IP_HASH_RETENTION_DAYS', 30),
        'spam_retention_days' => (int) env('ENQUIRY_SPAM_RETENTION_DAYS', 30),
        'retention_days' => (int) env('ENQUIRY_RETENTION_DAYS', 730),
        'per_ip_per_hour' => (int) env('RATE_LIMIT_ENQUIRIES_PER_HOUR', 5),
        'per_ip_per_day' => (int) env('RATE_LIMIT_ENQUIRIES_PER_DAY', 20),
    ],

    'rate_limits' => [
        'public_api_per_minute' => (int) env('RATE_LIMIT_PUBLIC_API', 120),
        'login_per_minute' => (int) env('RATE_LIMIT_LOGIN', 5),
    ],
];

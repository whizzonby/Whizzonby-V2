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

    /*
    | Sprint 4: procurement centre. Retention periods are PROPOSED defaults for owner and legal
    | review (docs/business/PROCUREMENT_OWNER_ACTIONS.md); no statutory period is implied.
    */
    // Company policy documents (procurement:policy-documents): who owns and approves them.
    'policies' => [
        'ceo' => env('POLICY_CEO', 'Jame Udo Watson, Chief Executive Officer'),
        'cto' => env('POLICY_CTO', 'Leonard Makafui Senahey, Chief Technology Officer'),
        'approver' => env('POLICY_APPROVER', 'Chief Executive Officer'),
    ],

    'procurement' => [
        // Reminder windows before each deadline. Keys: <n>d (days) or <n>h (hours).
        'reminder_offsets' => array_values(array_filter(explode(',', (string) env('PROCUREMENT_REMINDER_OFFSETS', '30d,14d,7d,3d,24h')))),
        'access' => [
            'ttl_days' => (int) env('PROCUREMENT_ACCESS_TTL_DAYS', 14),
            'max_downloads' => (int) env('PROCUREMENT_ACCESS_MAX_DOWNLOADS', 10),
            'code_ttl_minutes' => (int) env('PROCUREMENT_ACCESS_CODE_TTL_MINUTES', 10),
            'code_max_attempts' => (int) env('PROCUREMENT_ACCESS_CODE_MAX_ATTEMPTS', 5),
            'codes_per_grant' => (int) env('PROCUREMENT_ACCESS_CODES_PER_GRANT', 5),
            'session_minutes' => (int) env('PROCUREMENT_ACCESS_SESSION_MINUTES', 30),
            'per_ip_per_minute' => (int) env('RATE_LIMIT_PROCUREMENT_ACCESS', 20),
        ],
        'requests' => [
            'per_ip_per_hour' => (int) env('RATE_LIMIT_DOCUMENT_REQUESTS_PER_HOUR', 5),
            'per_ip_per_day' => (int) env('RATE_LIMIT_DOCUMENT_REQUESTS_PER_DAY', 20),
        ],
        'retention' => [
            // Decided requests (and their grants) are erased this long after the decision.
            'request_days' => (int) env('PROCUREMENT_REQUEST_RETENTION_DAYS', 730),
            // Declined requests hold personal data with no ongoing purpose: shorter.
            'declined_request_days' => (int) env('PROCUREMENT_DECLINED_REQUEST_RETENTION_DAYS', 180),
            'spam_days' => (int) env('PROCUREMENT_SPAM_RETENTION_DAYS', 30),
            'ip_hash_days' => (int) env('PROCUREMENT_IP_HASH_RETENTION_DAYS', 30),
            'download_log_days' => (int) env('PROCUREMENT_DOWNLOAD_LOG_RETENTION_DAYS', 730),
            'mail_log_days' => (int) env('PROCUREMENT_MAIL_LOG_RETENTION_DAYS', 90),
        ],
    ],

    /*
    | Sprint 5: malware scanning (FileScanner). `none` keeps every upload quarantined until a
    | manual security review is recorded; that is a production release blocker (ADR-039).
    */
    // Sprint 6: SEO. Coded (non-CMS) public routes: a redirect may point at them but never replace them.
    'seo' => [
        'coded_paths' => ['/', '/about', '/our-approach', '/partnerships', '/contact', '/services', '/industries', '/our-work',
            '/case-studies', '/products', '/insights', '/newsletter', '/procurement', '/procurement/supplier-profile',
            '/procurement/capabilities', '/procurement/documents', '/procurement/compliance', '/procurement/tender-collaboration',
            '/procurement/enquiry', '/procurement/document-request'],
    ],

    // Sprint 6: marketing (ADR-049).
    'marketing' => [
        // Mailers for the two streams. In development both use the default (log) mailer.
        'transactional_mailer' => env('MAIL_TRANSACTIONAL_MAILER'),
        'marketing_mailer' => env('MAIL_MARKETING_MAILER'),
        'from_address' => env('MAIL_MARKETING_FROM_ADDRESS', env('MAIL_FROM_ADDRESS', 'hello@whizzonby.com')),
        // Real campaign sending is off unless explicitly enabled for an environment with verified SES.
        'sending_enabled' => (bool) env('MARKETING_SENDING_ENABLED', false),
        // Comma-separated internal addresses allowed to receive test sends.
        'test_recipients' => array_values(array_filter(array_map('trim', explode(',', (string) env('MARKETING_TEST_RECIPIENTS', ''))))),
        'confirm_token_days' => 7,
        'consent_text_version' => env('NEWSLETTER_CONSENT_VERSION', 'newsletter-consent-draft-2026-12'),
        // SNS topics allowed to post delivery notifications (ARNs, comma-separated). Empty: webhook disabled.
        'sns_topic_arns' => array_values(array_filter(array_map('trim', explode(',', (string) env('SES_SNS_TOPIC_ARNS', ''))))),
    ],

    // Sprint 6: first-party analytics (ADR-050).
    'analytics' => [
        'enabled' => (bool) env('ANALYTICS_ENABLED', true),
        'raw_retention_days' => (int) env('ANALYTICS_RAW_RETENTION_DAYS', 30),
    ],

    // Sprint 6: Insights.
    'insights' => [
        // Live articles a topic needs before its page is indexed (fewer: the page exists but is noindex).
        'indexable_topic_min' => (int) env('INSIGHTS_INDEXABLE_TOPIC_MIN', 3),
    ],

    'files' => [
        'scanner' => env('FILE_SCANNER', 'none'), // none | clamd | clamscan
        'clamd_address' => env('CLAMD_ADDRESS', 'tcp://127.0.0.1:3310'),
        'clamscan_binary' => env('CLAMSCAN_BINARY', 'clamscan'),
        'timeout' => (int) env('FILE_SCANNER_TIMEOUT', 30),
    ],
];

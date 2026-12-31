<?php

namespace App\Modules\Analytics;

use App\Modules\Analytics\Models\AnalyticsEvent;
use Illuminate\Support\Str;

/**
 * First-party, privacy-conscious analytics (spec §31–§32, ADR-050).
 *
 * Records an event name, the page path (no query string), the referring host (no path), the five
 * allowlisted utm parameters and, for content views, the item slug. Never: names, emails, phone
 * numbers, free text, IP addresses, user agents, cookies, visitor or session identifiers, tokens or
 * private paths. Page views come from the browser only after analytics consent; conversions are
 * recorded server-side when the server has accepted the submission, with a dedupe key so each
 * conversion counts once. A dependency-free module: other modules call it, it calls none of them.
 */
class Analytics
{
    /** Events the browser may send (after consent). */
    public const CLIENT_EVENTS = ['page_view', 'service_view', 'industry_view', 'case_study_view', 'article_view', 'campaign_landing_view', 'contact_cta_click'];

    /** Events only the server records. */
    public const SERVER_EVENTS = ['enquiry_submitted', 'procurement_enquiry_submitted', 'document_request_submitted', 'public_document_download', 'newsletter_confirmation'];

    /** Paths that are never recorded: admin, previews, secure access links, subscription token pages. */
    private const EXCLUDED = ['#^/admin#', '#^/preview/#', '#^/procurement/access/#', '#^/newsletter/(confirm|preferences|unsubscribe)#', '#^/api/#', '#^/__#'];

    public const UTM = ['utm_source', 'utm_medium', 'utm_campaign', 'utm_content', 'utm_term'];

    /**
     * A browser event. Invalid or excluded input is dropped silently (returns false): analytics
     * must never break the site or store something it shouldn't.
     *
     * @param  array<string,mixed>  $input
     */
    public function recordClient(array $input): bool
    {
        if (! config('whizzonby.analytics.enabled', true) || ! in_array($input['event'] ?? null, self::CLIENT_EVENTS, true)) {
            return false;
        }
        $path = self::path($input['path'] ?? null);
        if ($path === null) {
            return false;
        }
        AnalyticsEvent::query()->create(['event' => $input['event'], 'path' => $path, 'referrer_host' => self::host($input['referrer'] ?? null),
            'subject_slug' => self::slug($input['subject'] ?? null), 'created_at' => now()] + self::utm($input));

        return true;
    }

    /**
     * A server-confirmed conversion, counted once per dedupe key (for example "enquiry:42").
     *
     * @param  array<string,mixed>  $context  path, utm values (already validated by the caller's request)
     */
    public function conversion(string $event, string $dedupeKey, array $context = [], ?int $campaignId = null): bool
    {
        if (! in_array($event, self::SERVER_EVENTS, true)) {
            return false;
        }
        // ON CONFLICT DO NOTHING: a duplicate is skipped without aborting the caller's transaction
        // (a caught unique violation would still poison a PostgreSQL transaction).
        $inserted = AnalyticsEvent::query()->insertOrIgnore([['event' => $event, 'path' => self::path($context['path'] ?? null),
            'dedupe_key' => $dedupeKey === '' ? null : Str::limit($dedupeKey, 120, ''), 'marketing_campaign_id' => $campaignId,
            'subject_slug' => self::slug($context['subject'] ?? null), 'is_fixture' => false, 'created_at' => now()] + self::utm($context)]);

        return $inserted > 0;
    }

    public static function path(mixed $value): ?string
    {
        if (! is_string($value) || $value === '' || ! str_starts_with($value, '/') || str_starts_with($value, '//')) {
            return null;
        }
        $path = strtolower((string) parse_url($value, PHP_URL_PATH));
        if ($path === '' || strlen($path) > 300 || ! preg_match('#^[a-z0-9/_\-.]*$#', $path)) {
            return null;
        }
        foreach (self::EXCLUDED as $re) {
            if (preg_match($re, $path)) {
                return null;
            }
        }

        return rtrim($path, '/') ?: '/';
    }

    /** Referring host only, and never our own. */
    public static function host(mixed $value): ?string
    {
        if (! is_string($value) || $value === '') {
            return null;
        }
        $host = strtolower((string) parse_url($value, PHP_URL_HOST));
        $own = strtolower((string) parse_url((string) config('whizzonby.frontend_url'), PHP_URL_HOST));

        return $host !== '' && $host !== $own && preg_match('/^[a-z0-9.-]{1,120}$/', $host) ? $host : null;
    }

    /** @param array<string,mixed> $input @return array<string,?string> */
    public static function utm(array $input): array
    {
        $out = [];
        foreach (self::UTM as $k) {
            $v = $input[$k] ?? null;
            $out[$k] = is_string($v) && preg_match('/^[A-Za-z0-9 ._+\-:\/]{1,100}$/', $v) ? mb_strtolower(trim($v)) : null;
        }

        return $out;
    }

    private static function slug(mixed $value): ?string
    {
        return is_string($value) && preg_match('/^[a-z0-9-]{1,160}$/', $value) ? $value : null;
    }
}

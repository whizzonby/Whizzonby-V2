<?php

namespace App\Modules\Marketing;

use App\Modules\Insights\ArticleBody;
use Illuminate\Support\Str;

/**
 * Email campaign content (spec §26–§27): an introduction, a few sections, optional featured
 * articles (by slug, resolved from live Insights at send time), one call to action on this site,
 * all plain text or sanitised inline markup. No images carry essential information, no tracking.
 *
 * {intro:html, sections[{heading, html}], article_slugs[], cta:{label, path}, closing:text}
 */
final class EmailContent
{
    public const TEMPLATES = [
        'insights_digest' => 'Engineering insights digest',
        'announcement' => 'Company announcement',
        'featured_article' => 'Featured technical article',
        'partnership_update' => 'Technology partnership update',
    ];

    /** @param array<string,mixed>|null $c @return array<string,mixed> */
    public static function normalise(?array $c): array
    {
        $path = trim((string) ($c['cta']['path'] ?? ''));

        return [
            'intro' => ArticleBody::inline($c['intro'] ?? null),
            'sections' => array_values(array_filter(array_map(fn ($s) => is_array($s) && (trim(strip_tags((string) ($s['heading'] ?? ''))) !== '' || ArticleBody::inline($s['html'] ?? null))
                ? ['heading' => Str::limit(trim(strip_tags((string) ($s['heading'] ?? ''))), 160, '') ?: null, 'html' => ArticleBody::inline($s['html'] ?? null)] : null,
                (array) ($c['sections'] ?? [])))),
            'article_slugs' => array_slice(array_values(array_filter(array_map('strval', (array) ($c['article_slugs'] ?? [])),
                fn ($s) => preg_match('/^[a-z0-9-]{1,160}$/', $s) === 1)), 0, 6),
            // Internal paths only, so a campaign can't send readers to an arbitrary site.
            'cta' => preg_match('#^/[a-z0-9/_\-]*$#i', $path) && trim((string) ($c['cta']['label'] ?? '')) !== ''
                ? ['label' => Str::limit(trim(strip_tags((string) $c['cta']['label'])), 40, ''), 'path' => $path] : null,
            'closing' => Str::limit(trim(strip_tags((string) ($c['closing'] ?? ''))), 400, '') ?: null,
        ];
    }
}

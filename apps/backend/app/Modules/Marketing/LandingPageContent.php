<?php

namespace App\Modules\Marketing;

use App\Modules\Insights\ArticleBody;
use Illuminate\Support\Str;

/**
 * Structured landing-page content (spec §19). Fixed sections, each optional except the hero and
 * the enquiry CTA, all plain text or sanitised inline markup. "Approved experience" is chosen by
 * slug from approved case studies and resolved at render time, so it can't reference
 * unapproved work.
 *
 * {hero:{eyebrow,headline,intro}, problem:{heading,html}, capabilities:{heading,items[{title,text}]},
 *  approach:{heading,steps[{title,text}]}, experience:{heading,case_study_slugs[]}, faqs[{question,answer}],
 *  cta:{heading,text,label}}
 */
final class LandingPageContent
{
    /** @param array<string,mixed>|null $c @return array<string,mixed> */
    public static function normalise(?array $c): array
    {
        $t = fn ($v, int $max = 300) => Str::limit(trim(strip_tags((string) ($v ?? ''))), $max, '') ?: null;
        $pairs = fn ($list, string $a, string $b) => array_values(array_filter(array_map(
            fn ($i) => is_array($i) && $t($i[$a] ?? null) ? [$a => $t($i[$a], 160), $b => $t($i[$b] ?? null, 600)] : null,
            is_array($list) ? $list : [])));

        return [
            'hero' => ['eyebrow' => $t($c['hero']['eyebrow'] ?? null, 80), 'headline' => $t($c['hero']['headline'] ?? null, 160),
                'intro' => $t($c['hero']['intro'] ?? null, 600)],
            'problem' => ['heading' => $t($c['problem']['heading'] ?? null, 160), 'html' => ArticleBody::inline($c['problem']['html'] ?? null)],
            'capabilities' => ['heading' => $t($c['capabilities']['heading'] ?? null, 160), 'items' => $pairs($c['capabilities']['items'] ?? [], 'title', 'text')],
            'approach' => ['heading' => $t($c['approach']['heading'] ?? null, 160), 'steps' => $pairs($c['approach']['steps'] ?? [], 'title', 'text')],
            'experience' => ['heading' => $t($c['experience']['heading'] ?? null, 160),
                'case_study_slugs' => array_values(array_filter(array_map(fn ($s) => preg_match('/^[a-z0-9-]{1,160}$/', (string) $s) ? (string) $s : null,
                    (array) ($c['experience']['case_study_slugs'] ?? []))))],
            'faqs' => $pairs($c['faqs'] ?? [], 'question', 'answer'),
            'cta' => ['heading' => $t($c['cta']['heading'] ?? null, 160) ?? 'Discuss your requirements',
                'text' => $t($c['cta']['text'] ?? null, 400), 'label' => $t($c['cta']['label'] ?? null, 40) ?? 'Start a conversation'],
        ];
    }

    /** What blocks submission for approval. @param array<string,mixed> $c @return list<string> */
    public static function blockers(array $c): array
    {
        $out = [];
        if (empty($c['hero']['headline'])) {
            $out[] = 'Add the hero headline.';
        }
        if (empty($c['hero']['intro'])) {
            $out[] = 'Add the introduction.';
        }
        if (empty($c['problem']['html']) && empty($c['capabilities']['items'])) {
            $out[] = 'Describe the audience\'s problem or the relevant capabilities.';
        }

        return $out;
    }
}

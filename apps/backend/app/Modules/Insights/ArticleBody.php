<?php

namespace App\Modules\Insights;

use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HtmlSanitizer\HtmlSanitizer as SymfonySanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;

/**
 * Article content as typed blocks (spec §10). Every block is validated and every piece of inline
 * text is sanitised to a small allowlist (strong, em, code, links, line breaks), so no arbitrary
 * HTML or script ever reaches the public site. Code, tables and quotations are plain text and are
 * escaped by the frontend.
 *
 * Blocks: heading{level 2|3, text} · paragraph{html} · list{ordered, items[html]} ·
 * table{caption, header[], rows[][]} · code{language, code} · quote{text, source} ·
 * image{media_id, alt, caption, diagram} · callout{variant note|warning|limitation, title, html} ·
 * cta{text, label, href}
 */
final class ArticleBody
{
    public const TYPES = ['heading', 'paragraph', 'list', 'table', 'code', 'quote', 'image', 'callout', 'cta'];

    public const MAX_BLOCKS = 200;

    private static ?SymfonySanitizer $inline = null;

    /**
     * @param  array<int|string, mixed>|null  $blocks  raw blocks, accepting Filament Builder shape {type, data}
     * @return list<array<string,mixed>>
     *
     * @throws ValidationException
     */
    public static function normalise(?array $blocks): array
    {
        $out = [];
        $ids = [];
        foreach (array_values($blocks ?? []) as $i => $raw) {
            $type = (string) ($raw['type'] ?? '');
            $d = is_array($raw['data'] ?? null) ? $raw['data'] : $raw;
            if (! in_array($type, self::TYPES, true)) {
                throw ValidationException::withMessages(['body' => 'Block '.($i + 1).' has an unknown type.']);
            }
            $block = match ($type) {
                'heading' => self::heading($d, $ids),
                'paragraph' => ['html' => self::required(self::inline($d['html'] ?? null), $i, 'text')],
                'list' => ['ordered' => (bool) ($d['ordered'] ?? false), 'items' => self::items(
                    isset($d['items_text']) ? preg_split('/\R/', (string) $d['items_text']) : ($d['items'] ?? []), $i)],
                'table' => self::table($d, $i),
                'code' => ['language' => Str::limit(preg_replace('/[^a-z0-9+#.-]/i', '', (string) ($d['language'] ?? '')) ?? '', 24, ''),
                    'code' => self::required(rtrim((string) ($d['code'] ?? '')), $i, 'code')],
                'quote' => ['text' => self::required(trim(strip_tags((string) ($d['text'] ?? ''))), $i, 'quotation'),
                    'source' => trim(strip_tags((string) ($d['source'] ?? ''))) ?: null],
                'image' => self::image($d, $i),
                'callout' => ['variant' => in_array($d['variant'] ?? 'note', ['note', 'warning', 'limitation'], true) ? $d['variant'] : 'note',
                    'title' => trim(strip_tags((string) ($d['title'] ?? ''))) ?: null,
                    'html' => self::required(self::inline($d['html'] ?? null), $i, 'text')],
                'cta' => self::cta($d, $i),
            };
            $out[] = ['type' => $type] + $block;
            if (count($out) > self::MAX_BLOCKS) {
                throw ValidationException::withMessages(['body' => 'An article can have at most '.self::MAX_BLOCKS.' blocks.']);
            }
        }

        return $out;
    }

    /**
     * Stored blocks in the admin editor's shape ({type, data}), with lists as one item per line
     * and table rows as cell lists. normalise() accepts both shapes.
     *
     * @param  list<array<string,mixed>>  $blocks
     * @return list<array{type:string, data:array<string,mixed>}>
     */
    public static function toEditor(array $blocks): array
    {
        return array_map(function (array $b) {
            $type = (string) $b['type'];
            unset($b['type'], $b['id']);
            if ($type === 'list') {
                $b['items_text'] = implode("\n", array_map(fn ($i) => html_entity_decode(strip_tags((string) $i)), $b['items'] ?? []));
                unset($b['items']);
            }
            if ($type === 'table') {
                $b['rows'] = array_map(fn ($r) => ['cells' => $r], $b['rows'] ?? []);
            }

            return ['type' => $type, 'data' => $b];
        }, $blocks);
    }

    /** Plain text of the body, for reading time and search. @param list<array<string,mixed>> $blocks */
    public static function plainText(array $blocks): string
    {
        $parts = [];
        foreach ($blocks as $b) {
            $parts[] = match ($b['type']) {
                'heading' => $b['text'],
                'paragraph', 'callout' => strip_tags((string) $b['html']),
                'list' => implode(' ', array_map('strip_tags', $b['items'])),
                'table' => implode(' ', array_merge($b['header'], ...$b['rows'])),
                'code' => $b['code'],
                'quote' => $b['text'],
                'image' => (string) ($b['caption'] ?? ''),
                'cta' => (string) $b['text'],
                default => '',
            };
        }

        return trim(preg_replace('/\s+/u', ' ', html_entity_decode(implode(' ', $parts))) ?? '');
    }

    /** Minutes at 200 words per minute, from the actual text; at least 1. @param list<array<string,mixed>> $blocks */
    public static function readingMinutes(array $blocks): int
    {
        $words = str_word_count(self::plainText($blocks));

        return max(1, (int) round($words / 200));
    }

    /** Table of contents from level-2 and level-3 headings. @param list<array<string,mixed>> $blocks @return list<array{id:string,text:string,level:int}> */
    public static function toc(array $blocks): array
    {
        return array_values(array_map(fn ($b) => ['id' => $b['id'], 'text' => $b['text'], 'level' => $b['level']],
            array_filter($blocks, fn ($b) => $b['type'] === 'heading')));
    }

    /** Media ids referenced by image blocks. @param list<array<string,mixed>> $blocks @return list<int> */
    public static function mediaIds(array $blocks): array
    {
        return array_values(array_map(fn ($b) => (int) $b['media_id'], array_filter($blocks, fn ($b) => $b['type'] === 'image')));
    }

    public static function inline(mixed $html): ?string
    {
        if (! is_string($html) || trim($html) === '') {
            return null;
        }
        self::$inline ??= new SymfonySanitizer((new HtmlSanitizerConfig)
            ->allowElement('strong')->allowElement('em')->allowElement('code')->allowElement('br')
            ->allowElement('a', ['href'])
            ->allowLinkSchemes(['https', 'mailto'])->allowRelativeLinks()
            ->forceAttribute('a', 'rel', 'noopener noreferrer')
            ->withMaxInputLength(20_000));
        // Paragraph wrappers from rich-text editors are dropped: each block is one paragraph.
        $html = preg_replace('#</?p[^>]*>#i', ' ', $html) ?? $html;
        $clean = trim(self::$inline->sanitize($html));

        return $clean === '' ? null : $clean;
    }

    /** @param array<string,mixed> $d @param array<string,true> $ids @return array<string,mixed> */
    private static function heading(array $d, array &$ids): array
    {
        $text = trim(strip_tags((string) ($d['text'] ?? '')));
        if ($text === '') {
            throw ValidationException::withMessages(['body' => 'A heading block is empty.']);
        }
        $base = Str::slug(Str::limit($text, 60, '')) ?: 'section';
        $id = $base;
        for ($n = 2; isset($ids[$id]); $n++) {
            $id = "{$base}-{$n}";
        }
        $ids[$id] = true;

        return ['level' => (int) ($d['level'] ?? 2) === 3 ? 3 : 2, 'text' => Str::limit($text, 200, ''), 'id' => $id];
    }

    /** @return list<string> */
    private static function items(mixed $items, int $i): array
    {
        $out = [];
        foreach (is_array($items) ? $items : [] as $item) {
            $html = self::inline(is_array($item) ? ($item['html'] ?? $item['text'] ?? null) : $item);
            if ($html !== null) {
                $out[] = $html;
            }
        }
        if ($out === []) {
            throw ValidationException::withMessages(['body' => 'List block '.($i + 1).' has no items.']);
        }

        return $out;
    }

    /** @param array<string,mixed> $d @return array<string,mixed> */
    private static function table(array $d, int $i): array
    {
        $cell = fn ($v) => Str::limit(trim(strip_tags((string) $v)), 500, '');
        $header = array_values(array_map($cell, is_array($d['header'] ?? null) ? $d['header'] : []));
        $rows = [];
        foreach (is_array($d['rows'] ?? null) ? $d['rows'] : [] as $row) {
            $cells = is_array($row) ? (isset($row['cells']) && is_array($row['cells']) ? $row['cells'] : $row) : [];
            $rows[] = array_values(array_map($cell, $cells));
        }
        if ($header === [] || $rows === []) {
            throw ValidationException::withMessages(['body' => 'Table block '.($i + 1).' needs a header row and at least one row.']);
        }

        return ['caption' => $cell($d['caption'] ?? '') ?: null, 'header' => $header, 'rows' => $rows];
    }

    /** @param array<string,mixed> $d @return array<string,mixed> */
    private static function image(array $d, int $i): array
    {
        $alt = trim(strip_tags((string) ($d['alt'] ?? '')));
        if (empty($d['media_id']) || $alt === '') {
            throw ValidationException::withMessages(['body' => 'Image block '.($i + 1).' needs an image and alternative text.']);
        }

        return ['media_id' => (int) $d['media_id'], 'alt' => Str::limit($alt, 300, ''), 'caption' => trim(strip_tags((string) ($d['caption'] ?? ''))) ?: null,
            'diagram' => (bool) ($d['diagram'] ?? false)];
    }

    /** @param array<string,mixed> $d @return array<string,mixed> */
    private static function cta(array $d, int $i): array
    {
        $href = trim((string) ($d['href'] ?? ''));
        // Internal paths only: a CTA can never send readers to an arbitrary site.
        if (! preg_match('#^/[a-z0-9/_\-?=&%.]*$#i', $href) || str_starts_with($href, '//')) {
            throw ValidationException::withMessages(['body' => 'CTA block '.($i + 1).' must link to a page on this site (a path starting with /).']);
        }

        return ['text' => self::required(trim(strip_tags((string) ($d['text'] ?? ''))), $i, 'text'),
            'label' => self::required(Str::limit(trim(strip_tags((string) ($d['label'] ?? ''))), 60, ''), $i, 'button label'), 'href' => $href];
    }

    private static function required(?string $value, int $i, string $what): string
    {
        if ($value === null || $value === '') {
            throw ValidationException::withMessages(['body' => 'Block '.($i + 1)." needs {$what}."]);
        }

        return $value;
    }
}

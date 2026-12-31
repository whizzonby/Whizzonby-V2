<?php

namespace App\Modules\Insights;

use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * References cited by an article (spec §10, §16): the actual source, its URL and the date it was
 * accessed. A reference without an access date is shown to editors as "access date not recorded",
 * so unverified citations can't slip through review unnoticed.
 */
final class ArticleReferences
{
    /**
     * @param  array<int|string, mixed>|null  $refs
     * @return list<array{title:string, publisher:?string, url:?string, accessed_on:?string, note:?string}>
     */
    public static function normalise(?array $refs): array
    {
        $out = [];
        foreach (array_values($refs ?? []) as $i => $r) {
            $title = trim(strip_tags((string) ($r['title'] ?? '')));
            if ($title === '') {
                throw ValidationException::withMessages(['references' => 'Reference '.($i + 1).' needs a title.']);
            }
            $url = trim((string) ($r['url'] ?? ''));
            if ($url !== '' && (! str_starts_with($url, 'https://') || filter_var($url, FILTER_VALIDATE_URL) === false)) {
                throw ValidationException::withMessages(['references' => 'Reference '.($i + 1).' must use an https:// address.']);
            }
            $accessed = null;
            if (! empty($r['accessed_on'])) {
                $date = Carbon::parse((string) $r['accessed_on']);
                if ($date->isFuture()) {
                    throw ValidationException::withMessages(['references' => 'Reference '.($i + 1).' has an access date in the future.']);
                }
                $accessed = $date->toDateString();
            }
            $out[] = [
                'title' => Str::limit($title, 300, ''),
                'publisher' => Str::limit(trim(strip_tags((string) ($r['publisher'] ?? ''))), 160, '') ?: null,
                'url' => $url ?: null,
                'accessed_on' => $accessed,
                'note' => Str::limit(trim(strip_tags((string) ($r['note'] ?? ''))), 300, '') ?: null,
            ];
        }

        return $out;
    }

    /** @param list<array<string,mixed>> $refs */
    public static function unverifiedCount(array $refs): int
    {
        return count(array_filter($refs, fn ($r) => empty($r['accessed_on'])));
    }
}

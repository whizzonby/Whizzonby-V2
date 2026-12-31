<?php

namespace App\Modules\Insights;

use App\Modules\Content\Models\MediaAsset;
use App\Modules\Content\PublicContent;
use App\Modules\Insights\Models\Article;
use App\Modules\Portfolio\Models\PreviewToken;

/**
 * Private preview of an article's working copy (spec §12) for an editor's expiring token. Never
 * cached, noindex, served only to the Next.js server with the internal token. Images in previews
 * are shown only if public, so private media never leaks through a preview link.
 */
class InsightsPreview
{
    /** @return array{type:string,data:array<string,mixed>}|null */
    public function build(PreviewToken $token): ?array
    {
        $a = $token->previewable;
        if (! $a instanceof Article || $a->status->value === 'archived') {
            return null;
        }
        $a->loadMissing(['primaryTopic', 'topics', 'author', 'featuredImage']);
        $media = MediaAsset::query()->whereIn('id', ArticleBody::mediaIds($a->body ?? []))->get()->keyBy('id');
        $body = array_values(array_filter(array_map(function ($b) use ($media) {
            if ($b['type'] !== 'image') {
                return $b;
            }
            $img = PublicContent::presentImage($media->get($b['media_id']));

            return $img ? ['type' => 'image', 'image' => $img, 'alt' => $b['alt'], 'caption' => $b['caption'], 'diagram' => $b['diagram']] : null;
        }, $a->body ?? [])));
        $type = $a->article_type;

        return ['type' => 'article', 'data' => [
            'title' => $a->title,
            'slug' => $a->slug,
            'href' => $a->publicPath(),
            'subtitle' => $a->subtitle,
            'summary' => $a->summary,
            'type' => ['value' => $type->value, 'label' => $type->label(), 'schema' => $type->schemaType()],
            'primary_topic' => $a->primaryTopic ? ['title' => $a->primaryTopic->title, 'slug' => $a->primaryTopic->slug] : null,
            'topics' => $a->topics->map(fn ($t) => ['title' => $t->title, 'slug' => $t->slug])->values()->all(),
            'author' => $a->author ? ['name' => $a->author->display_name, 'slug' => $a->author->slug, 'title' => $a->author->professional_title,
                'is_organisation' => $a->author->is_organisation] : null,
            'image' => PublicContent::presentImage($a->featuredImage),
            'image_caption' => $a->image_caption,
            'body' => $body,
            'toc' => ArticleBody::toc($a->body ?? []),
            'references' => $a->references ?? [],
            'tags' => $a->tags ?? [],
            'reading_minutes' => ArticleBody::readingMinutes($a->body ?? []),
            'published_at' => $a->published_at?->toIso8601String(),
            'updated_at' => null,
            'related_services' => [], 'related_industries' => [], 'related_case_studies' => [], 'related_articles' => [],
            'publication_status' => $a->status->label(),
        ]];
    }
}

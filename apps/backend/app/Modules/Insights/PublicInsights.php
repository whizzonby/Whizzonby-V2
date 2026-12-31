<?php

namespace App\Modules\Insights;

use App\Modules\Content\Models\MediaAsset;
use App\Modules\Content\Models\Service;
use App\Modules\Content\PublicContent;
use App\Modules\Insights\Enums\ArticleType;
use App\Modules\Insights\Models\Article;
use App\Modules\Insights\Models\Author;
use App\Modules\Insights\Models\Topic;
use App\Modules\Portfolio\Models\CaseStudy;
use App\Modules\Portfolio\Models\Industry;
use App\Modules\Portfolio\PublicPortfolio;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * Public read model for Insights (spec §7–§18). Everything comes from each article's live
 * version: drafts, scheduled articles, unapproved revisions and withdrawn articles never appear,
 * in lists, details, related content, the sitemap or the route manifest. Cached under the shared
 * content version, bumped on every editorial change.
 */
class PublicInsights
{
    private const TTL = 10;

    /** Articles a topic needs before its page may be indexed; below it the page is noindex. */
    public static function indexableTopicMin(): int
    {
        return (int) config('whizzonby.insights.indexable_topic_min', 3);
    }

    /** @return array<string,mixed> live articles keyed by live slug, newest first */
    public function snapshot(): array
    {
        return Cache::remember(PublicContent::versionedKey('insights:snapshot'), now()->addMinutes(self::TTL), fn () => $this->build());
    }

    public function hasContent(): bool
    {
        return $this->snapshot()['articles'] !== [];
    }

    /** @return array{items:list<array<string,mixed>>, pagination:array<string,int>} */
    public function index(?string $topic = null, ?string $type = null, int $page = 1, int $perPage = 12): array
    {
        $items = collect($this->snapshot()['articles'])
            ->filter(fn ($a) => $topic === null || in_array($topic, array_column($a['topics'], 'slug'), true))
            ->filter(fn ($a) => $type === null || $a['type']['value'] === $type)
            ->map(fn ($a) => $this->summary($a))->values();

        return $this->paginate($items, $page, $perPage);
    }

    /** @return list<array<string,mixed>> */
    public function featured(int $limit = 3): array
    {
        return collect($this->snapshot()['articles'])->filter(fn ($a) => $a['is_featured'])->take($limit)->map(fn ($a) => $this->summary($a))->values()->all();
    }

    /** @return array<string,mixed>|null */
    public function article(string $slug): ?array
    {
        $a = $this->snapshot()['articles'][$slug] ?? null;
        if ($a === null) {
            return null;
        }
        $all = $this->snapshot()['articles'];
        $related = collect($a['related_article_ids'])->map(fn ($id) => collect($all)->firstWhere('id', $id))->filter()->take(3);
        // Fill up to three with articles sharing a topic: same primary topic first, then any shared
        // topic, newest first within each. A transparent rule, never unrelated filler.
        $topics = array_column($a['topics'], 'slug');
        if ($related->count() < 3 && $topics !== []) {
            $primary = $a['primary_topic']['slug'] ?? null;
            $related = $related->concat(collect($all)
                ->filter(fn ($o) => $o['id'] !== $a['id'] && ! $related->contains('id', $o['id']) && array_intersect($topics, array_column($o['topics'], 'slug')) !== [])
                ->sortBy(fn ($o) => ($o['primary_topic']['slug'] ?? null) === $primary ? 0 : 1)
                ->take(3 - $related->count()));
        }
        unset($a['related_article_ids'], $a['id']);

        return $a + ['related_articles' => $related->map(fn ($o) => $this->summary($o))->values()->all()];
    }

    /** @return list<array<string,mixed>> active topics that have live articles */
    public function topics(): array
    {
        return array_values(array_filter($this->snapshot()['topics'], fn ($t) => $t['article_count'] > 0));
    }

    /** @return array<string,mixed>|null */
    public function topic(string $slug, int $page = 1): ?array
    {
        $t = $this->snapshot()['topics'][$slug] ?? null;
        if ($t === null || $t['article_count'] === 0) {
            return null;
        }

        return $t + ['indexable' => $t['article_count'] >= self::indexableTopicMin()] + $this->index($slug, null, $page, 12);
    }

    /** @return array<string,mixed>|null */
    public function author(string $slug): ?array
    {
        $au = $this->snapshot()['authors'][$slug] ?? null;
        if ($au === null) {
            return null;
        }
        $articles = collect($this->snapshot()['articles'])->filter(fn ($a) => ($a['author']['slug'] ?? null) === $slug)->map(fn ($a) => $this->summary($a))->values()->all();

        return $au + ['articles' => $articles, 'indexable' => count($articles) >= 2];
    }

    /**
     * Live articles explicitly related to a service, industry or case study, or matching the
     * procurement rule (topics Public Sector Technology or Technology Partnerships).
     *
     * @return list<array<string,mixed>>
     */
    public function relatedTo(string $type, string $slug, int $limit = 3): array
    {
        return collect($this->snapshot()['articles'])
            ->filter(fn ($a) => match ($type) {
                'service' => in_array($slug, $a['related_slugs']['services'], true),
                'industry' => in_array($slug, $a['related_slugs']['industries'], true),
                'case_study' => in_array($slug, $a['related_slugs']['case_studies'], true),
                'procurement' => array_intersect(['public-sector-technology', 'technology-partnerships'], array_column($a['topics'], 'slug')) !== [],
                default => false,
            })->take($limit)->map(fn ($a) => $this->summary($a))->values()->all();
    }

    /** @return list<string> */
    public function paths(): array
    {
        $s = $this->snapshot();
        if ($s['articles'] === []) {
            return [];
        }

        return [
            // The listing and the newsletter page exist only while something is live.
            '/insights', '/newsletter',
            ...array_map(fn ($a) => $a['href'], array_values($s['articles'])),
            ...array_map(fn ($t) => '/insights/topics/'.$t['slug'], array_filter($this->topics(), fn ($t) => $t['article_count'] > 0)),
            ...array_map(fn ($au) => '/insights/authors/'.$au['slug'], array_values($s['authors'])),
        ];
    }

    /** Indexable URLs only: the landing page, articles, and topics and authors with enough content. @return list<array{path:string,updated_at:?string}> */
    public function sitemapEntries(): array
    {
        $s = $this->snapshot();
        if ($s['articles'] === []) {
            return [];
        }
        $entries = [['path' => '/insights', 'updated_at' => null]];
        foreach ($s['articles'] as $a) {
            if (($a['seo']['robots'] ?? '') === '' || ! str_contains((string) $a['seo']['robots'], 'noindex')) {
                $entries[] = ['path' => $a['href'], 'updated_at' => $a['updated_at']];
            }
        }
        foreach ($this->topics() as $t) {
            if ($t['article_count'] >= self::indexableTopicMin()) {
                $entries[] = ['path' => '/insights/topics/'.$t['slug'], 'updated_at' => null];
            }
        }
        foreach (array_keys($s['authors']) as $slug) {
            if (($this->author($slug)['indexable'] ?? false) === true) {
                $entries[] = ['path' => '/insights/authors/'.$slug, 'updated_at' => null];
            }
        }

        return $entries;
    }

    /** @param array<string,mixed> $a @return array<string,mixed> */
    private function summary(array $a): array
    {
        return array_intersect_key($a, array_flip(['title', 'slug', 'href', 'subtitle', 'summary', 'type', 'primary_topic', 'author',
            'image', 'published_at', 'updated_at', 'reading_minutes', 'is_featured']));
    }

    /** @param Collection<array-key, mixed> $items @return array{items:list<array<string,mixed>>, pagination:array<string,int>} */
    private function paginate(Collection $items, int $page, int $perPage): array
    {
        $total = $items->count();
        $last = max(1, (int) ceil($total / $perPage));
        $page = min(max(1, $page), $last);

        return ['items' => $items->forPage($page, $perPage)->values()->all(),
            'pagination' => ['total' => $total, 'page' => $page, 'per_page' => $perPage, 'last_page' => $last]];
    }

    /** @return array<string,mixed> */
    private function build(): array
    {
        $articles = Article::query()->live()->with(['liveVersion', 'seo'])->orderByDesc('published_at')->get();
        $topics = Topic::query()->where('is_active', true)->orderBy('display_order')->orderBy('title')->get()->keyBy('id');
        $authors = Author::query()->visible()->with('photo')->get()->keyBy('id');
        $mediaIds = [];
        foreach ($articles as $a) {
            $snap = $a->liveVersion->snapshot ?? [];
            $mediaIds[] = $snap['featured_media_id'] ?? null;
            foreach (ArticleBody::mediaIds($snap['body'] ?? []) as $id) {
                $mediaIds[] = $id;
            }
        }
        $media = MediaAsset::query()->whereIn('id', array_filter($mediaIds))->get()->keyBy('id');
        $services = Service::query()->published()->get(['id', 'slug', 'title'])->keyBy('id');
        $industries = Industry::query()->published()->get(['id', 'slug', 'title'])->keyBy('id');
        $caseStudies = collect(app(PublicPortfolio::class)->snapshot()['case_studies']);
        $caseStudyById = CaseStudy::query()->whereIn('slug', $caseStudies->keys()->all())->get(['id', 'slug', 'title'])->keyBy('id');

        $topicOut = fn (?int $id) => ($t = $topics->get($id)) ? ['title' => $t->title, 'slug' => $t->slug] : null;
        $out = [];
        $counts = [];
        foreach ($articles as $a) {
            $snap = $a->liveVersion->snapshot ?? null;
            if ($snap === null || $a->live_slug === null) {
                continue;
            }
            $author = $authors->get($snap['author_id'] ?? 0);
            $topicIds = array_values(array_unique(array_filter([...(array) ($snap['topic_ids'] ?? []), $snap['primary_topic_id'] ?? null])));
            foreach ($topicIds as $tid) {
                $counts[$tid] = ($counts[$tid] ?? 0) + 1;
            }
            $body = array_map(function ($b) use ($media) {
                if ($b['type'] === 'image') {
                    $img = PublicContent::presentImage($media->get($b['media_id']));

                    // An image that is no longer public is dropped rather than shown broken.
                    return $img === null ? null : ['type' => 'image', 'image' => $img, 'alt' => $b['alt'], 'caption' => $b['caption'], 'diagram' => $b['diagram']];
                }

                return $b;
            }, $snap['body'] ?? []);
            $type = ArticleType::tryFrom((string) ($snap['article_type'] ?? '')) ?? ArticleType::TechnicalArticle;
            $updated = $a->liveVersion?->approved_at;
            $out[$a->live_slug] = [
                'id' => $a->id,
                'title' => $snap['title'],
                'slug' => $a->live_slug,
                'href' => '/insights/'.$a->live_slug,
                'subtitle' => $snap['subtitle'] ?? null,
                'summary' => $snap['summary'] ?? null,
                'type' => ['value' => $type->value, 'label' => $type->label(), 'schema' => $type->schemaType()],
                'primary_topic' => $topicOut($snap['primary_topic_id'] ?? null),
                'topics' => array_values(array_filter(array_map($topicOut, $topicIds))),
                'author' => $author ? ['name' => $author->display_name, 'slug' => $author->slug, 'title' => $author->professional_title,
                    'is_organisation' => $author->is_organisation] : null,
                'image' => PublicContent::presentImage($media->get($snap['featured_media_id'] ?? 0)),
                'image_caption' => $snap['image_caption'] ?? null,
                'body' => array_values(array_filter($body)),
                'toc' => ArticleBody::toc($snap['body'] ?? []),
                'references' => $snap['references'] ?? [],
                'tags' => $snap['tags'] ?? [],
                'reading_minutes' => (int) ($snap['reading_minutes'] ?? ArticleBody::readingMinutes($snap['body'] ?? [])),
                'is_featured' => $a->is_featured,
                'published_at' => $a->published_at?->toIso8601String(),
                'updated_at' => $updated && $a->published_at && $updated->gt($a->published_at) ? $updated->toIso8601String() : null,
                'related_services' => collect($snap['related']['services'] ?? [])->map(fn ($id) => $services->get($id))->filter()
                    ->map(fn ($s) => ['title' => $s->title, 'slug' => $s->slug, 'href' => '/services/'.$s->slug])->values()->all(),
                'related_industries' => collect($snap['related']['industries'] ?? [])->map(fn ($id) => $industries->get($id))->filter()
                    ->map(fn ($i) => ['title' => $i->title, 'slug' => $i->slug, 'href' => '/industries/'.$i->slug])->values()->all(),
                'related_case_studies' => collect($snap['related']['case_studies'] ?? [])->map(fn ($id) => $caseStudyById->get($id))->filter()
                    ->map(fn ($c) => ['title' => $c->title, 'slug' => $c->slug, 'href' => '/case-studies/'.$c->slug])->values()->all(),
                'related_slugs' => [
                    'services' => collect($snap['related']['services'] ?? [])->map(fn ($id) => $services->get($id)?->slug)->filter()->values()->all(),
                    'industries' => collect($snap['related']['industries'] ?? [])->map(fn ($id) => $industries->get($id)?->slug)->filter()->values()->all(),
                    'case_studies' => collect($snap['related']['case_studies'] ?? [])->map(fn ($id) => $caseStudyById->get($id)?->slug)->filter()->values()->all(),
                ],
                'related_article_ids' => $snap['related']['articles'] ?? [],
                'seo' => PublicContent::presentSeo($a->seo) ?? [],
            ];
        }
        $topicList = [];
        foreach ($topics as $t) {
            $topicList[$t->slug] = ['title' => $t->title, 'slug' => $t->slug, 'description' => $t->description, 'article_count' => $counts[$t->id] ?? 0];
        }
        $authorList = [];
        foreach ($authors as $au) {
            if (collect($out)->contains(fn ($a) => ($a['author']['slug'] ?? null) === $au->slug)) {
                $authorList[$au->slug] = ['name' => $au->display_name, 'slug' => $au->slug, 'title' => $au->professional_title,
                    'biography' => $au->biography, 'expertise' => $au->expertise ?? [], 'links' => $au->links ?? [],
                    'is_organisation' => $au->is_organisation, 'photo' => PublicContent::presentImage($au->photo)];
            }
        }

        return ['articles' => $out, 'topics' => $topicList, 'authors' => $authorList];
    }
}

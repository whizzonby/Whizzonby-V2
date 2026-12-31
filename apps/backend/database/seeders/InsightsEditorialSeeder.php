<?php

namespace Database\Seeders;

use App\Modules\Content\Models\Service;
use App\Modules\Insights\Enums\ArticleStatus;
use App\Modules\Insights\Models\Article;
use App\Modules\Insights\Models\Author;
use App\Modules\Insights\Models\Topic;
use App\Modules\Portfolio\Models\Industry;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Sprint 6 §14–§15: the ten content pillars, the organisational author and the twelve initial
 * article drafts (database/seeders/content/insights/*.json).
 *
 * - Every article is created as a Draft and is never submitted, approved or published here.
 * - Existing articles are left untouched (matched by slug), so editors' changes are never lost.
 * - The "Whizzonby Engineering" author is created unverified and not public: a member of staff
 *   must approve organisational authorship before any article can be submitted.
 * - References point to real, authoritative sources, but their access dates are left empty:
 *   an editor must open each one, check it supports the text, and record the date.
 */
class InsightsEditorialSeeder extends Seeder
{
    /** @var array<string,string> slug => title, in display order */
    public const TOPICS = [
        'software-engineering' => 'Software Engineering',
        'cloud-and-devops' => 'Cloud and DevOps',
        'cybersecurity' => 'Cybersecurity',
        'ai-and-data' => 'AI and Data',
        'digital-transformation' => 'Digital Transformation',
        'mobile-development' => 'Mobile Development',
        'technology-consultancy' => 'Technology Consultancy',
        'public-sector-technology' => 'Public Sector Technology',
        'international-development' => 'International Development',
        'technology-partnerships' => 'Technology Partnerships',
    ];

    public function run(): void
    {
        $order = 0;
        foreach (self::TOPICS as $slug => $title) {
            Topic::query()->firstOrCreate(['slug' => $slug], ['title' => $title, 'display_order' => $order++, 'is_active' => true]);
        }

        $author = Author::query()->firstOrCreate(['slug' => 'whizzonby-engineering'], [
            'display_name' => 'Whizzonby Engineering',
            'is_organisation' => true,
            'biography' => 'Articles written and reviewed by the Whizzonby engineering team.',
        ]);

        $topics = Topic::query()->pluck('id', 'slug');
        $services = Service::query()->pluck('id', 'slug');
        $industries = Industry::query()->pluck('id', 'slug');

        foreach (glob(database_path('seeders/content/insights/*.json')) ?: [] as $file) {
            /** @var array<string,mixed> $d */
            $d = json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
            if (Article::query()->where('slug', $d['slug'])->exists()) {
                continue;
            }
            DB::transaction(function () use ($d, $author, $topics, $services, $industries) {
                $a = new Article;
                $a->fill([
                    'title' => $d['title'], 'slug' => $d['slug'], 'subtitle' => $d['subtitle'] ?? null, 'summary' => $d['summary'],
                    'article_type' => $d['article_type'], 'primary_topic_id' => $topics[$d['primary_topic']] ?? null,
                    'author_id' => $author->id, 'body' => $d['body'], 'references' => $d['references'] ?? [], 'tags' => $d['tags'] ?? [],
                    'editorial_notes' => trim(($d['editorial_notes'] ?? '')."\n\nSeeded draft (Sprint 6). Before submitting: check every reference and record its access date, check every statement against its source, add a diagram where suggested, and review internal links."),
                ]);
                $a->forceFill(['status' => ArticleStatus::Draft])->save();
                $a->topics()->sync(collect($d['topics'] ?? [])->map(fn ($s) => $topics[$s] ?? null)->filter()->values()->all());
                foreach (array_values($d['services'] ?? []) as $i => $slug) {
                    if (isset($services[$slug])) {
                        $a->relatedServices()->attach($services[$slug], ['sort_order' => $i]);
                    }
                }
                foreach (array_values($d['industries'] ?? []) as $i => $slug) {
                    if (isset($industries[$slug])) {
                        $a->relatedIndustries()->attach($industries[$slug], ['sort_order' => $i]);
                    }
                }
            });
        }
    }
}

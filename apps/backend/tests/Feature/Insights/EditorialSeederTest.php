<?php

use App\Modules\Insights\ArticleBody;
use App\Modules\Insights\ArticleReferences;
use App\Modules\Insights\Enums\ArticleStatus;
use App\Modules\Insights\Models\Article;
use App\Modules\Insights\Models\Author;
use App\Modules\Insights\PublicInsights;
use Database\Seeders\ContentSeeder;
use Database\Seeders\InsightsEditorialSeeder;
use Database\Seeders\PortfolioSeeder;

/* Sprint 6 §15: twelve substantive drafts, never published, never overwritten. */

beforeEach(function () {
    $this->seed(ContentSeeder::class);
    $this->seed(PortfolioSeeder::class);
});

it('seeds twelve substantive drafts that stay unpublished', function () {
    $this->seed(InsightsEditorialSeeder::class);
    $articles = Article::query()->whereIn('slug', collect(glob(database_path('seeders/content/insights/*.json')))
        ->map(fn ($f) => json_decode((string) file_get_contents($f), true)['slug']))->get();

    expect($articles)->toHaveCount(12);
    foreach ($articles as $a) {
        expect($a->status)->toBe(ArticleStatus::Draft)
            ->and($a->live_version_id)->toBeNull()
            ->and(str_word_count(ArticleBody::plainText($a->body)))->toBeGreaterThan(500)
            ->and($a->topics()->count())->toBeGreaterThan(0)
            ->and(count($a->references))->toBeGreaterThanOrEqual(3)
            // Access dates are left for an editor to verify.
            ->and(ArticleReferences::unverifiedCount($a->references))->toBe(count($a->references))
            ->and(collect($a->body)->contains(fn ($b) => $b['type'] === 'callout' || $b['type'] === 'cta'))->toBeTrue();
        foreach ($a->references as $r) {
            expect($r['url'])->toStartWith('https://');
        }
    }
    expect(app(PublicInsights::class)->hasContent())->toBeFalse();
    $this->getJson('/api/v1/insights')->assertOk()->assertJsonPath('meta.pagination.total', 0);
});

it('needs a member of staff to approve the organisational author', function () {
    $this->seed(InsightsEditorialSeeder::class);
    $author = Author::query()->where('slug', 'whizzonby-engineering')->firstOrFail();
    expect($author->isVisible())->toBeFalse();
});

it('never overwrites an article an editor has changed', function () {
    $this->seed(InsightsEditorialSeeder::class);
    $a = Article::query()->where('slug', 'practical-guide-to-aws-infrastructure-cost-optimisation')->firstOrFail();
    $a->update(['summary' => 'Edited by an editor.']);
    $this->seed(InsightsEditorialSeeder::class);
    expect($a->fresh()->summary)->toBe('Edited by an editor.')
        ->and(Article::query()->where('slug', $a->slug)->count())->toBe(1);
});

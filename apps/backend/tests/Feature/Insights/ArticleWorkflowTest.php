<?php

use App\Modules\Content\PublicContent;
use App\Modules\Content\Routes\PublicRoutes;
use App\Modules\Identity\Approvals\ApprovalDomain;
use App\Modules\Identity\Approvals\ApprovalPolicy;
use App\Modules\Identity\Role;
use App\Modules\Insights\ArticleBody;
use App\Modules\Insights\ArticleReferences;
use App\Modules\Insights\ArticleWorkflow;
use App\Modules\Insights\Enums\ArticleStatus;
use App\Modules\Insights\PublicInsights;
use App\Modules\Portfolio\Models\PreviewToken;
use App\Modules\Seo\Models\Redirect;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;

/*
| Sprint 6 §10–§18: articles, editorial workflow, live versions, scheduling, withdrawal and
| draft isolation across the API, sitemap and route manifest.
*/

beforeEach(fn () => $this->actingAs(admin()));

describe('content model', function () {
    it('sanitises rich text, keeps code as text and rejects external CTAs and images without alt text', function () {
        $a = insightsArticle(['body' => [
            ['type' => 'paragraph', 'data' => ['html' => '<p>Safe <strong>bold</strong> <code>x</code><script>alert(1)</script> <a href="javascript:alert(1)">bad</a> <img src=x onerror=alert(1)></p>']],
            ['type' => 'code', 'data' => ['language' => 'bash', 'code' => "echo '<script>'"]],
        ]]);
        $html = $a->body[0]['html'];
        expect($html)->toContain('<strong>bold</strong>')->toContain('<code>x</code>')->not->toContain('script')->not->toContain('javascript')->not->toContain('onerror')
            ->and($a->body[1]['code'])->toBe("echo '<script>'");
        expect(fn () => insightsArticle(['slug' => 'x1', 'body' => [['type' => 'cta', 'data' => ['text' => 'Go', 'label' => 'Go', 'href' => 'https://evil.example']]]]))->toThrow(ValidationException::class)
            ->and(fn () => insightsArticle(['slug' => 'x2', 'body' => [['type' => 'image', 'data' => ['media_id' => 1, 'alt' => '']]]]))->toThrow(ValidationException::class)
            ->and(fn () => insightsArticle(['slug' => 'x3', 'body' => [['type' => 'raw_html', 'data' => ['html' => '<div>']]]]))->toThrow(ValidationException::class);
    });

    it('calculates reading time from the text and builds a table of contents with unique anchors', function () {
        $words = implode(' ', array_fill(0, 600, 'word'));
        $a = insightsArticle(['body' => [['type' => 'heading', 'data' => ['text' => 'Setup']], ['type' => 'paragraph', 'data' => ['html' => $words]], ['type' => 'heading', 'data' => ['text' => 'Setup', 'level' => 3]]]]);
        $snap = app(ArticleWorkflow::class)->snapshot($a->load(['topics', 'relatedServices', 'relatedIndustries', 'relatedCaseStudies', 'relatedArticles']));
        expect($snap['reading_minutes'])->toBe(3)
            ->and(ArticleBody::toc($a->body))->toBe([['id' => 'setup', 'text' => 'Setup', 'level' => 2], ['id' => 'setup-2', 'text' => 'Setup', 'level' => 3]]);
    });

    it('requires https references and flags missing access dates', function () {
        expect(fn () => insightsArticle(['references' => [['title' => 'Bad', 'url' => 'http://insecure.example']]]))->toThrow(ValidationException::class);
        $a = insightsArticle(['slug' => 'refs', 'references' => [['title' => 'OWASP Top 10', 'url' => 'https://owasp.org/Top10/'], ['title' => 'NCSC', 'url' => 'https://www.ncsc.gov.uk/', 'accessed_on' => '2026-12-01']]]);
        expect(ArticleReferences::unverifiedCount($a->references))->toBe(1);
    });
});

describe('editorial workflow', function () {
    it('lists blockers before review and needs a verified author', function () {
        $a = insightsArticle(['summary' => null]);
        expect(app(ArticleWorkflow::class)->blockers($a))->toContain('Write the summary.');
        expect(fn () => app(ArticleWorkflow::class)->submitForReview($a, admin()))->toThrow(ValidationException::class);
        $author = insightsAuthor(['display_name' => '[TEST] Unverified']);
        $author->forceFill(['verified_at' => null])->saveQuietly();
        expect(app(ArticleWorkflow::class)->blockers(insightsArticle(['slug' => 'ua', 'author_id' => $author->id])))
            ->toContain('The author profile is not verified and public yet (Insights → Authors).');
    });

    it('approves into an immutable version and publishes it; the API serves the live version only', function () {
        $a = publishArticle(insightsArticle());
        expect($a->status)->toBe(ArticleStatus::Published)->and($a->live_slug)->toBe($a->slug)
            ->and(app(PublicInsights::class)->article($a->slug)['title'])->toBe('[TEST] Building reliable pipelines');
        $this->getJson('/api/v1/insights/'.$a->slug)->assertOk()->assertJsonPath('data.title', '[TEST] Building reliable pipelines')
            ->assertJsonMissingPath('data.editorial_notes');
        expect(fn () => $a->versions()->first()->update(['change_summary' => 'x']))->toThrow(LogicException::class);
    });

    it('keeps the live version public while a revision is drafted, until the revision is approved and published', function () {
        $a = publishArticle(insightsArticle());
        $a->update(['title' => '[TEST] Revised title (unreviewed)']);
        expect($a->refresh()->status)->toBe(ArticleStatus::Draft)->and($a->live_version_id)->not->toBeNull();
        $this->getJson('/api/v1/insights/'.$a->live_slug)->assertOk()->assertJsonPath('data.title', '[TEST] Building reliable pipelines');
        publishArticle($a);
        $this->getJson('/api/v1/insights/'.$a->refresh()->live_slug)->assertJsonPath('data.title', '[TEST] Revised title (unreviewed)');
    });

    it('sends approved content back to draft when it materially changes', function () {
        $a = insightsArticle();
        $wf = app(ArticleWorkflow::class);
        $wf->submitForReview($a, admin());
        $wf->approve($a->refresh(), admin());
        $a->refresh()->update(['summary' => 'A different summary']);
        expect($a->refresh()->status)->toBe(ArticleStatus::Draft)->and($a->approved_version_id)->toBeNull()
            ->and($a->events()->where('action', 'material_change')->exists())->toBeTrue();
    });

    it('schedules publication: nothing leaks before the time, and the scheduler publishes it once', function () {
        $a = insightsArticle();
        $wf = app(ArticleWorkflow::class);
        $wf->submitForReview($a, admin());
        $wf->approve($a->refresh(), admin());
        $wf->schedule($a->refresh(), admin(), now()->addHour());
        expect($a->refresh()->status)->toBe(ArticleStatus::Scheduled);
        $this->getJson('/api/v1/insights/'.$a->slug)->assertNotFound();
        $this->getJson('/api/v1/insights')->assertJsonCount(0, 'data');
        expect(app(PublicRoutes::class)->manifest()['paths'])->not->toContain('/insights/'.$a->slug)
            ->and(collect(app(PublicInsights::class)->sitemapEntries())->pluck('path'))->not->toContain('/insights/'.$a->slug);
        $this->travel(61)->minutes();
        $this->artisan('insights:publish-scheduled')->assertSuccessful();
        $this->artisan('insights:publish-scheduled')->assertSuccessful();
        expect($a->refresh()->status)->toBe(ArticleStatus::Published)->and($a->events()->where('action', 'published')->count())->toBe(1);
        $this->getJson('/api/v1/insights/'.$a->slug)->assertOk();
    });

    it('withdraws: 404 in the API, removed from the sitemap and the route manifest', function () {
        $a = publishArticle(insightsArticle());
        expect(app(PublicRoutes::class)->manifest()['paths'])->toContain('/insights/'.$a->slug);
        app(ArticleWorkflow::class)->withdraw($a, admin(), 'Superseded by newer guidance');
        $this->getJson('/api/v1/insights/'.$a->slug)->assertNotFound();
        expect(app(PublicRoutes::class)->manifest()['paths'])->not->toContain('/insights/'.$a->slug)
            ->and(collect(app(PublicInsights::class)->sitemapEntries())->pluck('path'))->not->toContain('/insights/'.$a->slug);
    });

    it('returns for revision with a note and enforces review, approval and publication permissions', function () {
        $a = insightsArticle();
        app(ArticleWorkflow::class)->submitForReview($a, admin());
        expect(fn () => app(ArticleWorkflow::class)->returnForRevision($a->refresh(), admin(), ''))->toThrow(ValidationException::class);
        app(ArticleWorkflow::class)->returnForRevision($a->refresh(), admin(), 'Add a source for the second claim.');
        expect($a->refresh()->status)->toBe(ArticleStatus::Returned);
        $viewer = admin(Role::Viewer);
        expect(fn () => app(ArticleWorkflow::class)->submitForReview($a, $viewer))->toThrow(AuthorizationException::class);
    });

    it('refuses self-approval when four-eyes is on, and records it openly when off', function () {
        $author = admin();
        $this->actingAs($author);
        $a = insightsArticle();
        app(ArticleWorkflow::class)->submitForReview($a, $author);
        $p = ApprovalPolicy::query()->where('domain', ApprovalDomain::Articles->value)->first() ?? new ApprovalPolicy;
        $p->domain = ApprovalDomain::Articles;
        $p->four_eyes = true;
        $p->separate_publisher = false;
        $p->save();
        expect(fn () => app(ArticleWorkflow::class)->approve($a->refresh(), $author))->toThrow(ValidationException::class);
        $p->four_eyes = false;
        $p->save();
        app(ArticleWorkflow::class)->approve($a->refresh(), $author);
        expect($a->events()->where('action', 'approved')->first()->note)->toContain('Self-approved');
    });

    it('redirects the old address when a live article changes its slug', function () {
        $a = publishArticle(insightsArticle(['slug' => 'old-address']));
        $a->update(['slug' => 'new-address']);
        publishArticle($a);
        expect($a->refresh()->live_slug)->toBe('new-address');
        expect(collect(app(PublicRoutes::class)->manifest()['redirects'])->firstWhere('from', '/insights/old-address'))
            ->toMatchArray(['to' => '/insights/new-address', 'status' => 308]);
    })->skip(fn () => ! class_exists(Redirect::class), 'SEO redirect manager not built yet');
});

describe('public visibility', function () {
    it('shows topic and author pages only with live articles, indexable only with enough of them', function () {
        $this->getJson('/api/v1/insights/topics/cloud-and-devops')->assertNotFound();
        $a = publishArticle(insightsArticle());
        $this->getJson('/api/v1/insights/topics/cloud-and-devops')->assertOk()->assertJsonPath('data.indexable', false);
        $this->getJson('/api/v1/insights/authors/'.$a->author->slug)->assertOk()->assertJsonPath('data.indexable', false);
        foreach (['b', 'c'] as $s) {
            publishArticle(insightsArticle(['slug' => "t-{$s}", 'author_id' => $a->author_id]));
        }
        $this->getJson('/api/v1/insights/topics/cloud-and-devops')->assertJsonPath('data.indexable', true);
        $this->getJson('/api/v1/insights/authors/'.$a->author->slug)->assertJsonPath('data.indexable', true);
    });

    it('hides an article whose author is no longer public from the byline, and never exposes drafts in related content', function () {
        $live = publishArticle(insightsArticle(['slug' => 'live-one', 'is_featured' => true]));
        insightsArticle(['slug' => 'draft-one']);
        expect(collect(app(PublicInsights::class)->featured())->pluck('slug')->all())->toBe(['live-one'])
            ->and(app(PublicInsights::class)->article('live-one')['related_articles'])->toBe([]);
        $live->author->forceFill(['is_public' => false])->saveQuietly();
        PublicContent::bump();
        expect(app(PublicInsights::class)->article('live-one')['author'])->toBeNull();
    });

    it('previews the working copy only with a valid token through the internal API', function () {
        $a = insightsArticle(['slug' => 'preview-me']);
        $token = PreviewToken::issue(admin(), $a);
        config(['whizzonby.internal_api_token' => 'internal-test-token']);
        $this->getJson('/api/v1/preview/'.$token)->assertNotFound();
        $this->getJson('/api/v1/preview/'.$token, ['X-Internal-Token' => 'internal-test-token'])->assertOk()
            ->assertJsonPath('data.type', 'article')->assertJsonPath('data.data.title', '[TEST] Building reliable pipelines');
    });

    it('keeps the Insights navigation link hidden until an article is live', function () {
        expect(app(PublicInsights::class)->hasContent())->toBeFalse();
        publishArticle(insightsArticle());
        expect(app(PublicInsights::class)->hasContent())->toBeTrue();
    });
});

it('fills related articles from shared topics, same primary topic first, and never with unrelated articles', function () {
    $cloud = insightsTopic();
    $software = insightsTopic('software-engineering', 'Software Engineering');
    $security = insightsTopic('cybersecurity', 'Cybersecurity');
    $make = function (string $slug, $primary, array $topics) {
        $a = insightsArticle(['title' => "[TEST] {$slug}", 'slug' => $slug, 'primary_topic_id' => $primary->id]);
        $a->topics()->sync(collect($topics)->pluck('id')->all());

        return publishArticle($a);
    };
    $make('guide-software', $software, [$software]);
    $make('article-cloud-and-software', $cloud, [$cloud, $software]);
    $make('article-software-primary', $software, [$software]);
    $make('article-security', $security, [$security]);

    $related = collect(app(PublicInsights::class)->article('guide-software')['related_articles'])->pluck('slug');
    expect($related->all())->toBe(['article-software-primary', 'article-cloud-and-software'])
        ->and($related)->not->toContain('article-security');
});

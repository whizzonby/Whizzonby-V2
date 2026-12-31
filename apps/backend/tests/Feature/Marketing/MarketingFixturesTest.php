<?php

use App\Modules\Analytics\Models\AnalyticsEvent;
use App\Modules\BusinessDevelopment\Models\Suppression;
use App\Modules\Enquiries\Models\Enquiry;
use App\Modules\Insights\Enums\ArticleStatus;
use App\Modules\Insights\Models\Article;
use App\Modules\Marketing\Models\Campaign;
use App\Modules\Marketing\Models\EmailDeliveryEvent;
use App\Modules\Marketing\Models\LandingPage;
use App\Modules\Marketing\Models\NewsletterSubscriber;
use App\Modules\Marketing\Reporting\MarketingReports;
use Database\Seeders\ContentSeeder;
use Database\Seeders\InsightsEditorialSeeder;
use Illuminate\Support\Facades\Mail;

/* Sprint 6 §58: labelled, removable fixtures that never mix with real measurement. */

beforeEach(function () {
    Mail::fake();
    $this->seed(ContentSeeder::class);
    $this->seed(InsightsEditorialSeeder::class);
    admin(); // the fixtures run their workflows as the first super administrator
});

it('creates the labelled §58 fixtures through the real workflows and sends nothing', function () {
    $this->artisan('marketing:fixtures')->assertSuccessful();

    $articles = Article::query()->where('is_fixture', true)->get();
    expect($articles)->toHaveCount(3)
        ->and($articles->where('status', ArticleStatus::Published))->toHaveCount(2)
        ->and($articles->where('status', ArticleStatus::InReview))->toHaveCount(1)
        ->and($articles->pluck('title')->every(fn ($t) => str_starts_with($t, '[DEV FIXTURE]')))->toBeTrue();
    // The twelve editorial drafts are untouched.
    expect(Article::query()->where('is_fixture', false)->where('status', 'draft')->count())->toBe(12);

    expect(Campaign::query()->where('is_fixture', true)->first()->name)->toStartWith('[DEV FIXTURE]');
    expect(NewsletterSubscriber::query()->where('is_fixture', true)->pluck('email')->all())->each->toEndWith('@example.test');
    expect(Suppression::blocks('dev-fixture-reader-4@example.test', 'marketing'))->toBeTrue();
    expect(EmailDeliveryEvent::query()->where('is_fixture', true)->count())->toBe(1);
    $enquiry = Enquiry::query()->where('email', 'dev-fixture-enquirer@example.test')->firstOrFail();
    expect($enquiry->marketing_campaign_id)->toBe(Campaign::query()->where('is_fixture', true)->value('id'))->and($enquiry->channel)->toBe('email');
    Mail::assertNothingSent();

    // Visible in development, so the pages can be reviewed.
    $this->getJson('/api/v1/insights/dev-fixture-sample-technical-article')->assertOk();
    $this->getJson('/api/v1/campaigns/dev-fixture-cloud-cost-review')->assertOk();
});

it('keeps every fixture analytics row out of the reports', function () {
    $this->artisan('marketing:fixtures')->assertSuccessful();
    expect(AnalyticsEvent::query()->where('is_fixture', false)->count())->toBe(0);
    $r = app(MarketingReports::class);
    expect($r->measurementState())->toBe('not_measured')
        ->and($r->total('page_view', now()->subDay(), now()->addDay()))->toBe(0)
        ->and($r->total('enquiry_submitted', now()->subDay(), now()->addDay()))->toBe(0)
        ->and($r->newsletter()['subscribed'])->toBe(0);
});

it('never shows fixture articles or landing pages publicly in production', function () {
    $this->artisan('marketing:fixtures')->assertSuccessful();
    app()->detectEnvironment(fn () => 'production');
    expect(Article::query()->live()->where('is_fixture', true)->exists())->toBeFalse()
        ->and(LandingPage::query()->published()->where('is_fixture', true)->exists())->toBeFalse();
});

it('refuses to create fixtures twice', function () {
    $this->artisan('marketing:fixtures')->assertSuccessful();
    $this->artisan('marketing:fixtures')->assertFailed();
});

it('removes every fixture and nothing else', function () {
    $real = new NewsletterSubscriber;
    $real->forceFill(['email' => 'real-reader@example.test', 'status' => 'subscribed', 'source' => 'newsletter_page', 'consent_at' => now()])->save();
    $this->artisan('marketing:fixtures')->assertSuccessful();
    // A fixture reader unsubscribes through the normal flow, which writes an ordinary suppression.
    Suppression::record('dev-fixture-reader-1@example.test', 'marketing', 'Unsubscribed from the newsletter');
    $this->artisan('marketing:fixtures --remove')->assertSuccessful();
    expect(Suppression::blocks('dev-fixture-reader-1@example.test', 'marketing'))->toBeFalse();

    foreach (['marketing_campaigns', 'landing_pages', 'newsletter_subscribers', 'audience_segments', 'email_campaigns', 'analytics_events', 'articles', 'authors', 'email_delivery_events'] as $table) {
        $this->assertDatabaseMissing($table, ['is_fixture' => true]);
    }
    expect(Enquiry::query()->where('email', 'dev-fixture-enquirer@example.test')->exists())->toBeFalse()
        ->and(Suppression::blocks('dev-fixture-reader-4@example.test', 'marketing'))->toBeFalse()
        ->and(NewsletterSubscriber::query()->where('email', 'real-reader@example.test')->exists())->toBeTrue()
        ->and(Article::query()->where('status', 'draft')->count())->toBe(12);
    $this->getJson('/api/v1/insights/dev-fixture-sample-technical-article')->assertNotFound();
});

it('is never available in production', function () {
    app()->detectEnvironment(fn () => 'production');
    $this->artisan('marketing:fixtures')->assertFailed();
    expect(Campaign::query()->where('is_fixture', true)->exists())->toBeFalse();
});

<?php

use App\Filament\Pages\Marketing\Suppressions;
use App\Filament\Pages\Seo\PageMetadata;
use App\Filament\Pages\Seo\SocialImages;
use App\Modules\BusinessDevelopment\Models\Suppression;
use App\Modules\Content\Models\SeoMetadata;
use App\Modules\Content\Models\Service;
use App\Modules\Identity\Role;
use App\Modules\Marketing\Models\NewsletterSubscriber;
use App\Modules\Marketing\Newsletter;
use App\Modules\Seo\Models\SocialImage;
use App\Modules\Seo\SeoAudit;
use Database\Seeders\ContentSeeder;
use Livewire\Livewire;

/*
| Sprint 6: the Marketing, Insights, Analytics and SEO admin screens render for the right roles,
| empty and with records, and stay closed to roles without the permission.
*/

beforeEach(function () {
    $this->seed(ContentSeeder::class);
});

$paths = ['marketing', 'marketing/campaigns', 'marketing/landing-pages', 'marketing/email-campaigns', 'marketing/email-templates',
    'marketing/subscribers', 'marketing/segments', 'marketing/suppressions',
    'insights/articles', 'insights/topics', 'insights/authors', 'insights/calendar', 'insights/approvals',
    'analytics/acquisition', 'analytics/website', 'analytics/conversions', 'analytics/campaigns', 'analytics/content',
    'seo', 'seo/metadata', 'seo/redirects', 'seo/sitemap', 'seo/social-images'];

it('renders every Sprint 6 admin screen when empty', function () use ($paths) {
    $this->actingAs(adminWithMfa());
    foreach ($paths as $path) {
        $this->get('/admin/'.$path)->assertOk();
    }
});

it('renders every Sprint 6 admin screen with records', function () use ($paths) {
    $this->actingAs($u = adminWithMfa());
    $article = publishArticle(insightsArticle(['title' => '[TEST] Published article']));
    insightsArticle(['title' => '[TEST] Draft in progress', 'slug' => 'draft-in-progress']);
    app(Newsletter::class)->subscribe(['email' => 'reader@example.test', 'consent' => true], 'newsletter_page');
    foreach ($paths as $path) {
        $this->get('/admin/'.$path)->assertOk();
    }
    $this->get('/admin/insights/calendar')->assertSee('[TEST] Draft in progress');
    $this->get('/admin/insights/articles/'.$article->getRouteKey().'/edit')->assertOk();
    $this->get('/admin/marketing/subscribers/'.NewsletterSubscriber::query()->firstOrFail()->getRouteKey())->assertOk()->assertSee('Consent evidence');
});

it('shows not yet measured instead of zero when no visits are recorded', function () {
    $this->actingAs(adminWithMfa());
    $this->get('/admin/marketing')->assertOk()->assertSee('Not yet measured')->assertSee('No website visits have been measured yet');
});

it('keeps marketing screens closed to roles without the permission', function () {
    $this->actingAs(adminWithMfa(Role::ProcurementManager));
    foreach (['marketing/subscribers', 'marketing/suppressions', 'analytics/acquisition', 'seo', 'seo/redirects', 'insights/approvals'] as $path) {
        $this->get('/admin/'.$path)->assertForbidden();
    }
});

it('lets a marketing manager use marketing screens but not export subscribers or send', function () {
    $this->actingAs(adminWithMfa(Role::MarketingManager));
    foreach (['marketing', 'marketing/subscribers', 'analytics/campaigns', 'seo', 'seo/redirects', 'insights/articles'] as $path) {
        $this->get('/admin/'.$path)->assertOk();
    }
    $this->get('/admin/marketing/subscribers')->assertDontSee('Export CSV');
});

it('edits page metadata only for allowlisted models and audits it', function () {
    $this->actingAs(adminWithMfa(Role::MarketingManager));
    $service = Service::query()->published()->firstOrFail();
    Livewire::test(PageMetadata::class)
        ->callAction('editMetadata', ['meta_title' => 'Cloud platforms built to last', 'meta_description' => 'A description.', 'robots' => 'noindex', 'sitemap_include' => true],
            ['key' => 'service', 'id' => $service->id])
        ->assertHasNoActionErrors();
    $seo = SeoMetadata::query()->where(['seoable_type' => $service->getMorphClass(), 'seoable_id' => $service->id])->firstOrFail();
    expect($seo->meta_title)->toBe('Cloud platforms built to last')->and($seo->robots)->toBe('noindex');
    $this->assertDatabaseHas('audit_logs', ['event' => 'seo.metadata_updated']);
    // Noindex pages leave the sitemap.
    $paths = collect($this->getJson('/api/v1/site/sitemap')->json('data'))->pluck('path');
    expect($paths)->not->toContain($service->publicPath());
});

it('refuses an https-less canonical URL', function () {
    $this->actingAs(adminWithMfa());
    $service = Service::query()->published()->firstOrFail();
    Livewire::test(PageMetadata::class)
        ->callAction('editMetadata', ['canonical_url' => 'http://example.test/page'], ['key' => 'service', 'id' => $service->id])
        ->assertHasActionErrors(['canonical_url']);
});

it('sets a default social image per page type', function () {
    $this->actingAs(adminWithMfa());
    Livewire::test(SocialImages::class)->callAction('choose', ['media_asset_id' => null], ['type' => 'articles'])->assertHasNoActionErrors();
    expect(SocialImage::query()->where('page_type', 'articles')->exists())->toBeTrue();
    $this->getJson('/api/v1/site/social-images')->assertOk()->assertJsonPath('data.articles', null);
});

it('reports duplicate titles and broken internal links', function () {
    [$a, $b] = Service::query()->published()->take(2)->get()->all();
    $a->seo()->updateOrCreate([], ['meta_title' => 'Same title']);
    $b->seo()->updateOrCreate([], ['meta_title' => 'Same title']);
    publishArticle(insightsArticle(['body' => [['type' => 'paragraph', 'html' => 'See <a href="/services/does-not-exist">this</a>.']]]));
    $types = collect(app(SeoAudit::class)->run()['issues'])->pluck('type');
    expect($types)->toContain('Duplicate title')->toContain('Broken internal link');
});

it('suppresses an address by hash from the suppression screen without storing it', function () {
    $this->actingAs(adminWithMfa());
    Livewire::test(Suppressions::class)
        ->callTableAction('add', data: ['email' => 'Someone@Example.test', 'scope' => 'marketing', 'reason' => 'Asked by phone'])
        ->assertHasNoTableActionErrors();
    expect(Suppression::blocks('someone@example.test', 'marketing'))->toBeTrue();
    $this->assertDatabaseMissing('crm_suppressions', ['reason' => 'someone@example.test']);
});

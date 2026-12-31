<?php

use App\Modules\Analytics\Analytics;
use App\Modules\Analytics\Models\AnalyticsEvent;
use App\Modules\BusinessDevelopment\EnquiryConversion;
use App\Modules\BusinessDevelopment\Enums\LeadStatus;
use App\Modules\BusinessDevelopment\LeadWorkflow;
use App\Modules\Content\Routes\PublicRoutes;
use App\Modules\Enquiries\Models\Enquiry;
use App\Modules\Marketing\Enums\Channel;
use App\Modules\Marketing\MarketingWorkflow;
use App\Modules\Marketing\Models\Campaign;
use App\Modules\Marketing\Models\LandingPage;
use App\Modules\Marketing\PublicMarketing;
use Database\Seeders\ContentSeeder;
use Illuminate\Support\Facades\DB;

/*
| Sprint 6 §19–§20, §31–§35 (ADR-050): privacy-safe analytics, single-count conversions,
| attribution on enquiries carried into leads and opportunities, and campaign landing pages.
*/

beforeEach(function () {
    $this->seed(ContentSeeder::class);
    $this->actingAs(admin());
    config(['whizzonby.internal_api_token' => 'internal-test-token']);
});

function campaignWithPage(bool $publish = true, bool $indexable = false): LandingPage
{
    $c = Campaign::query()->where('slug', 'public-sector-cloud')->first() ?? new Campaign;
    $c->fill(['name' => '[TEST] Public sector cloud', 'slug' => 'public-sector-cloud', 'channel' => 'email'])->save();
    $p = new LandingPage;
    $p->fill(['slug' => 'public-sector-cloud', 'title' => '[TEST] Cloud for public bodies', 'marketing_campaign_id' => $c->id, 'indexable' => $indexable,
        'content' => ['hero' => ['headline' => 'Modern, secure cloud services', 'intro' => 'For public sector teams.'], 'problem' => ['html' => '<p>Legacy hosting is costly.</p>'],
            'experience' => ['case_study_slugs' => ['not-approved-case-study']]]])->save();
    if ($publish) {
        $wf = app(MarketingWorkflow::class);
        $wf->submitPage($p, admin());
        $wf->approvePage($p->refresh(), admin());
        $wf->publishPage($p->refresh(), admin());
    }

    return $p->refresh();
}

it('records only allowlisted, non-personal analytics through the internal relay', function () {
    $this->postJson('/api/v1/analytics/events', ['event' => 'page_view', 'path' => '/services'])->assertForbidden();
    $h = ['X-Internal-Token' => 'internal-test-token'];
    $this->postJson('/api/v1/analytics/events', ['event' => 'page_view', 'path' => '/services/cloud-devops?email=a@b.test&utm_source=x',
        'referrer' => 'https://www.google.com/search?q=private', 'utm_source' => 'linkedin', 'utm_medium' => 'social', 'email' => 'leak@example.test',
        'name' => 'Leaky'], $h)->assertNoContent();
    $this->postJson('/api/v1/analytics/events', ['event' => 'session_recording', 'path' => '/'], $h)->assertNoContent();
    foreach (['/admin/users', '/preview/abc', '/procurement/access/'.str_repeat('a', 64), '/newsletter/preferences', 'https://evil.example/x'] as $path) {
        $this->postJson('/api/v1/analytics/events', ['event' => 'page_view', 'path' => $path], $h)->assertNoContent();
    }
    expect(AnalyticsEvent::query()->count())->toBe(1);
    $e = AnalyticsEvent::query()->firstOrFail();
    expect($e->path)->toBe('/services/cloud-devops')->and($e->referrer_host)->toBe('www.google.com')->and($e->utm_source)->toBe('linkedin')
        ->and(json_encode($e->toArray()))->not->toContain('leak@example.test')->not->toContain('q=private')->not->toContain('Leaky');
});

it('counts a conversion once, server-side, with its attribution, and labels unknown attribution honestly', function () {
    $page = campaignWithPage();
    $payload = ['full_name' => 'Jo Example', 'email' => 'jo@example.test', 'country' => 'GB', 'category' => 'cloud-devops', 'privacy_acknowledged' => true,
        'description' => 'We want to modernise our hosting.', 'form_elapsed_ms' => 9000, 'campaign' => 'public-sector-cloud',
        'attribution' => ['first_touch' => ['utm_source' => 'newsletter', 'utm_medium' => 'email', 'utm_campaign' => 'public-sector-cloud', 'landing_path' => '/campaigns/public-sector-cloud'],
            'last_touch' => ['utm_source' => 'linkedin', 'utm_medium' => 'social']]];
    $this->postJson('/api/v1/enquiries', $payload)->assertCreated();
    $e = Enquiry::query()->latest('id')->firstOrFail();
    expect($e->marketing_campaign_id)->toBe($page->marketing_campaign_id)->and($e->landing_page_id)->toBe($page->id)
        ->and($e->channel)->toBe(Channel::Social->value)->and($e->attribution['first_touch']['utm_campaign'])->toBe('public-sector-cloud');
    expect(AnalyticsEvent::query()->where('event', 'enquiry_submitted')->count())->toBe(1);
    app(Analytics::class)->conversion('enquiry_submitted', 'enquiry:'.$e->id);
    expect(AnalyticsEvent::query()->where('event', 'enquiry_submitted')->count())->toBe(1);

    $this->postJson('/api/v1/enquiries', ['full_name' => 'No Tracking', 'email' => 'nt@example.test', 'country' => 'GB', 'category' => 'general',
        'privacy_acknowledged' => true, 'description' => 'A plain enquiry with no attribution.', 'form_elapsed_ms' => 9000])->assertCreated();
    expect(Enquiry::query()->latest('id')->first()->channel)->toBe('unknown');
});

it('rejects arbitrary attribution parameters', function () {
    $this->postJson('/api/v1/enquiries', ['full_name' => 'Jo', 'email' => 'jo2@example.test', 'country' => 'GB', 'category' => 'general', 'privacy_acknowledged' => true,
        'description' => 'Question about services.', 'form_elapsed_ms' => 9000, 'attribution' => ['first_touch' => ['gclid' => 'abc']]])->assertUnprocessable();
    $this->postJson('/api/v1/enquiries', ['full_name' => 'Jo', 'email' => 'jo3@example.test', 'country' => 'GB', 'category' => 'general', 'privacy_acknowledged' => true,
        'description' => 'Question about services.', 'form_elapsed_ms' => 9000, 'attribution' => ['first_touch' => ['utm_source' => str_repeat('a', 101)]]])->assertUnprocessable();
});

it('preserves attribution through enquiry → lead → opportunity', function () {
    $page = campaignWithPage();
    $this->postJson('/api/v1/enquiries', ['full_name' => 'Jo Example', 'email' => 'jo@example.test', 'country' => 'GB', 'category' => 'cloud-devops',
        'privacy_acknowledged' => true, 'description' => 'Hosting modernisation.', 'form_elapsed_ms' => 9000, 'campaign' => 'public-sector-cloud'])->assertCreated();
    $e = Enquiry::query()->latest('id')->firstOrFail();
    $r = app(EnquiryConversion::class)->convert($e, admin(), ['organisation_mode' => 'none', 'contact_mode' => 'none', 'create' => 'lead']);
    expect($r['lead']->marketing_campaign_id)->toBe($page->marketing_campaign_id)->and($r['lead']->channel)->toBe('email');
    foreach ([LeadStatus::Contacted, LeadStatus::Qualifying, LeadStatus::Qualified] as $s) {
        app(LeadWorkflow::class)->move($r['lead']->refresh(), admin(), $s, 'ok');
    }
    $o = app(LeadWorkflow::class)->convert($r['lead']->refresh(), admin(), ['title' => '[TEST] Opp', 'opportunity_type' => 'cloud_infrastructure']);
    expect($o->marketing_campaign_id)->toBe($page->marketing_campaign_id)->and($o->channel)->toBe('email')->and($o->enquiry_id)->toBe($e->id);
});

it('publishes landing pages only after approval, with explicit indexability and approved experience only', function () {
    $draft = campaignWithPage(false);
    $this->getJson('/api/v1/campaigns/public-sector-cloud')->assertNotFound();
    expect(app(PublicRoutes::class)->manifest()['paths'])->not->toContain('/campaigns/public-sector-cloud');
    $draft->delete();
    $page = campaignWithPage(true, false);
    $this->getJson('/api/v1/campaigns/public-sector-cloud')->assertOk()->assertJsonPath('data.indexable', false)
        ->assertJsonPath('data.content.experience.items', []);
    expect(app(PublicRoutes::class)->manifest()['paths'])->toContain('/campaigns/public-sector-cloud')
        ->and(collect(app(PublicMarketing::class)->sitemapEntries())->pluck('path'))->not->toContain('/campaigns/public-sector-cloud');
    // Editing a published page takes it offline until it is approved again.
    $page->update(['title' => '[TEST] Edited title']);
    $this->getJson('/api/v1/campaigns/public-sector-cloud')->assertNotFound();
});

it('aggregates daily without mixing fixtures with real data, and prunes old raw events', function () {
    AnalyticsEvent::query()->create(['event' => 'page_view', 'path' => '/', 'created_at' => now()]);
    AnalyticsEvent::query()->create(['event' => 'page_view', 'path' => '/', 'created_at' => now(), 'is_fixture' => true]);
    AnalyticsEvent::query()->create(['event' => 'page_view', 'path' => '/', 'created_at' => now()->subDays(40)]);
    $this->artisan('analytics:aggregate')->assertSuccessful();
    $this->artisan('analytics:aggregate')->assertSuccessful(); // idempotent
    $rows = DB::table('analytics_daily')->where('day', today()->toDateString())->get();
    expect($rows->where('is_fixture', false)->sum('count'))->toBe(1)->and($rows->where('is_fixture', true)->sum('count'))->toBe(1)
        ->and(AnalyticsEvent::query()->count())->toBe(2);
});

<?php

use App\Modules\BusinessDevelopment\EnquiryConversion;
use App\Modules\BusinessDevelopment\Enums\LeadStatus;
use App\Modules\BusinessDevelopment\Enums\PipelineStage;
use App\Modules\BusinessDevelopment\LeadWorkflow;
use App\Modules\BusinessDevelopment\Models\Suppression;
use App\Modules\BusinessDevelopment\PipelineWorkflow;
use App\Modules\Commercial\ContractWorkflow;
use App\Modules\Commercial\Models\Contract;
use App\Modules\Enquiries\Models\Enquiry;
use App\Modules\Insights\ArticleWorkflow;
use App\Modules\Insights\Enums\ArticleStatus;
use App\Modules\Marketing\Audience;
use App\Modules\Marketing\EmailWorkflow;
use App\Modules\Marketing\Mail\CampaignMail;
use App\Modules\Marketing\Mail\NewsletterConfirmationMail;
use App\Modules\Marketing\MarketingWorkflow;
use App\Modules\Marketing\Models\AudienceSegment;
use App\Modules\Marketing\Models\Campaign;
use App\Modules\Marketing\Models\EmailCampaign;
use App\Modules\Marketing\Models\LandingPage;
use App\Modules\Marketing\Models\NewsletterSubscriber;
use App\Modules\Marketing\Reporting\MarketingReports;
use Database\Seeders\ContentSeeder;
use Database\Seeders\CrmSeeder;
use Illuminate\Support\Facades\Mail;

/*
| Sprint 6 §55: the four marketing workflows end to end, through the real services and public
| API, with labelled test records only. No prospect is contacted: mail is faked and live
| campaign sending stays disabled.
*/

beforeEach(function () {
    Mail::fake();
    $this->seed(ContentSeeder::class);
    $this->seed(CrmSeeder::class);
    config(['whizzonby.internal_api_token' => 'internal-test-token']);
});

/** Enquiry → organisation, contact and lead → qualified → opportunity. */
function e2eQualifiedOpportunity(Enquiry $e, $u, string $title)
{
    $r = app(EnquiryConversion::class)->convert($e, $u, ['organisation_mode' => 'new', 'organisation_type' => 'ngo', 'contact_mode' => 'new', 'create' => 'lead', 'assigned_to' => $u->id]);
    foreach ([LeadStatus::Contacted, LeadStatus::Qualifying, LeadStatus::Qualified] as $s) {
        app(LeadWorkflow::class)->move($r['lead'], $u, $s, 'Need and budget confirmed (test record)');
    }

    return [$r['lead']->refresh(), app(LeadWorkflow::class)->convert($r['lead']->refresh(), $u, ['title' => $title, 'opportunity_type' => 'software_development'])];
}

it('organic acquisition: article → service page → enquiry → CRM → qualified lead → opportunity → attribution report', function () {
    $this->actingAs($u = admin());
    $article = publishArticle(insightsArticle(['title' => '[TEST] Cloud cost guide', 'slug' => 'test-cloud-cost-guide']), $u);
    $this->getJson('/api/v1/insights/test-cloud-cost-guide')->assertOk();
    $this->getJson('/api/v1/services/cloud-devops')->assertOk();

    // The visitor (with marketing consent) arrived on the article from search, then enquired.
    $this->postJson('/api/v1/enquiries', ['full_name' => '[TEST] Organic Visitor', 'organisation' => '[TEST] Organic Org', 'email' => 'organic@example.test',
        'country' => 'GB', 'category' => 'cloud-devops', 'privacy_acknowledged' => true, 'description' => 'We read your cost guide and want a review.',
        'form_elapsed_ms' => 9000, 'context_service' => 'cloud-devops',
        'attribution' => ['first_touch' => ['utm_source' => 'google', 'utm_medium' => 'organic', 'landing_path' => $article->publicPath()]]])->assertCreated();
    $e = Enquiry::query()->latest('id')->firstOrFail();
    expect($e->channel)->toBe('organic_search')->and($e->attribution['first_touch']['landing_path'])->toBe('/insights/test-cloud-cost-guide');

    [$lead, $o] = e2eQualifiedOpportunity($e, $u, '[TEST] Cloud cost review');
    expect($lead->channel)->toBe('organic_search')->and($o->channel)->toBe('organic_search');

    $funnel = collect(app(MarketingReports::class)->funnel(now()->subDay(), now()->addDay()))->firstWhere('channel', 'Organic search');
    expect($funnel)->toMatchArray(['enquiries' => 1, 'leads' => 1, 'qualified' => 1, 'opportunities' => 1, 'won' => 0]);
});

it('newsletter: subscribe → confirm → eligible → approved test campaign → test delivery → unsubscribe → suppression → blocked', function () {
    $u = admin();
    $this->postJson('/api/v1/newsletter/subscribe', ['email' => 'flow-reader@example.test', 'consent' => true, 'source' => 'newsletter_page',
        'topics' => ['cloud-and-devops'], 'form_elapsed_ms' => 5000])->assertStatus(202);
    $token = null;
    Mail::assertQueued(NewsletterConfirmationMail::class, function ($m) use (&$token) {
        $token = (fn () => $this->token)->call($m);

        return true;
    });
    $manage = $this->postJson('/api/v1/newsletter/confirm', ['token' => $token])->json('data.manage_token');
    $sub = NewsletterSubscriber::query()->where('email', 'flow-reader@example.test')->firstOrFail();
    expect(app(Audience::class)->stillEligible($sub))->toBeNull();

    $seg = new AudienceSegment;
    $seg->fill(['name' => '[TEST] Cloud readers', 'rules' => ['topics' => ['cloud-and-devops']]])->save();
    $c = new EmailCampaign;
    $c->fill(['name' => '[TEST] Digest', 'kind' => 'insights_digest', 'template' => 'insights_digest', 'subject' => '[TEST] New articles',
        'sender_name' => 'Whizzonby', 'audience_segment_id' => $seg->id, 'content' => ['intro' => 'Hello readers.']])->save();
    $wf = app(EmailWorkflow::class);
    $wf->submit($c, $u);
    $wf->approve($c->refresh(), $u);
    expect($c->refresh()->audience_snapshot['eligible_at_approval'])->toBe(1);

    // A verified test delivery goes only to the configured internal test address; live sending stays off.
    config(['whizzonby.marketing.test_recipients' => ['marketing-test@example.test']]);
    $wf->sendTest($c->refresh(), $u);
    Mail::assertSent(CampaignMail::class, fn ($m) => $m->hasTo('marketing-test@example.test'));
    Mail::assertNotSent(CampaignMail::class, fn ($m) => $m->hasTo('flow-reader@example.test'));

    $this->postJson("/api/v1/newsletter/unsubscribe/{$manage}")->assertOk();
    expect(Suppression::blocks('flow-reader@example.test', 'marketing'))->toBeTrue()
        ->and(app(Audience::class)->stillEligible($sub->refresh()))->not->toBeNull()
        ->and(app(Audience::class)->preview($seg->rules)['eligible'])->toBe(0);
});

it('editorial publication: draft → review → approval → scheduled → public → sitemap → withdrawal → 404 and sitemap removal', function () {
    $u = admin();
    $a = insightsArticle(['title' => '[TEST] Scheduled guide', 'slug' => 'test-scheduled-guide']);
    $wf = app(ArticleWorkflow::class);
    $wf->submitForReview($a, $u);
    $wf->approve($a->refresh(), $u);
    $wf->schedule($a->refresh(), $u, now()->addHour());
    expect($a->refresh()->status)->toBe(ArticleStatus::Scheduled);
    $this->getJson('/api/v1/insights/test-scheduled-guide')->assertNotFound();

    $this->travel(61)->minutes();
    expect($wf->publishDue())->toBe(1);
    $this->getJson('/api/v1/insights/test-scheduled-guide')->assertOk();
    expect(collect($this->getJson('/api/v1/site/sitemap')->json('data'))->pluck('path'))->toContain('/insights/test-scheduled-guide');
    expect($this->getJson('/api/v1/site/routes')->json('data.paths'))->toContain('/insights/test-scheduled-guide')->toContain('/insights')->toContain('/newsletter');

    $wf->withdraw($a->refresh(), $u, 'Superseded (test record)');
    $this->getJson('/api/v1/insights/test-scheduled-guide')->assertNotFound();
    expect(collect($this->getJson('/api/v1/site/sitemap')->json('data'))->pluck('path'))->not->toContain('/insights/test-scheduled-guide')
        ->and($this->getJson('/api/v1/site/routes')->json('data.paths'))->not->toContain('/insights/test-scheduled-guide')
        // Nothing live any more: the listing and the newsletter page go too.
        ->and($this->getJson('/api/v1/site/routes')->json('data.paths'))->not->toContain('/insights')->not->toContain('/newsletter');
});

it('campaign acquisition: approved landing page → consented attribution → enquiry → CRM → opportunity → confirmed outcome → campaign report', function () {
    $this->actingAs($u = adminWithMfa());
    verifiedCompanyFacts();
    $campaign = new Campaign;
    $campaign->fill(['name' => '[TEST] Council cloud', 'slug' => 'test-council-cloud', 'channel' => 'email'])->save();
    $p = new LandingPage;
    $p->fill(['slug' => 'test-council-cloud', 'title' => '[TEST] Cloud for councils', 'marketing_campaign_id' => $campaign->id,
        'content' => ['hero' => ['headline' => 'Secure cloud for councils', 'intro' => 'For local authority teams.'],
            'problem' => ['heading' => 'The challenge', 'html' => '<p>Ageing hosting is costly to run (test record).</p>']]])->save();
    $mw = app(MarketingWorkflow::class);
    $mw->submitPage($p, $u);
    $mw->approvePage($p->refresh(), $u);
    $mw->publishPage($p->refresh(), $u);
    $this->getJson('/api/v1/campaigns/test-council-cloud')->assertOk();

    $this->postJson('/api/v1/enquiries', ['full_name' => '[TEST] Council Officer', 'organisation' => '[TEST] Example Council', 'email' => 'officer@example.test',
        'country' => 'GB', 'category' => 'cloud-devops', 'privacy_acknowledged' => true, 'description' => 'We want to discuss moving services to the cloud.',
        'form_elapsed_ms' => 9000, 'campaign' => 'test-council-cloud',
        'attribution' => ['last_touch' => ['utm_source' => 'newsletter', 'utm_medium' => 'email', 'utm_campaign' => 'test-council-cloud', 'landing_path' => '/campaigns/test-council-cloud']]])->assertCreated();
    $e = Enquiry::query()->latest('id')->firstOrFail();
    expect($e->marketing_campaign_id)->toBe($campaign->id)->and($e->landing_page_id)->toBe($p->id);

    [, $o] = e2eQualifiedOpportunity($e, $u, '[TEST] Council cloud migration');
    expect($o->marketing_campaign_id)->toBe($campaign->id);
    $c = new Contract;
    $c->fill(['title' => '[TEST] Council cloud agreement', 'commercial_opportunity_id' => $o->id, 'organisation_id' => $o->organisation_id, 'contract_type' => 'fixed_price',
        'agreed_value' => '25000.00', 'currency' => 'GBP', 'start_on' => today(), 'end_on' => today()->addMonths(3), 'responsible_id' => $u->id]);
    $c->save();
    app(ContractWorkflow::class)->confirmExecution($c, $u, 'Signed by both parties (test record).');
    foreach ([PipelineStage::Discovery, PipelineStage::ProposalPreparation, PipelineStage::Negotiation, PipelineStage::ClosedWon] as $stage) {
        app(PipelineWorkflow::class)->move($o->refresh(), $u, $stage);
    }

    $row = collect(app(MarketingReports::class)->campaigns(now()->subDay(), now()->addDay()))->firstWhere('name', '[TEST] Council cloud');
    expect($row)->toMatchArray(['enquiries' => 1, 'qualified_leads' => 1, 'opportunities' => 1, 'won' => 1])
        ->and($row['contract_value'])->toBe(['GBP' => '25000.00'])
        // No views measured (no consented visits in this test): the rate is unavailable, not 0%.
        ->and($row['enquiry_rate'])->toBeNull();
    $this->get('/admin/analytics/campaigns')->assertOk()->assertSee('[TEST] Council cloud')->assertSee('Not available');
});

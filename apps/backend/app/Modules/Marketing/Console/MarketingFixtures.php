<?php

namespace App\Modules\Marketing\Console;

use App\Modules\Analytics\Models\AnalyticsEvent;
use App\Modules\BusinessDevelopment\Models\Suppression;
use App\Modules\Content\PublicContent;
use App\Modules\Enquiries\EnquiryService;
use App\Modules\Enquiries\Models\Enquiry;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Role;
use App\Modules\Insights\ArticleWorkflow;
use App\Modules\Insights\Models\Article;
use App\Modules\Insights\Models\Author;
use App\Modules\Insights\Models\Topic;
use App\Modules\Marketing\Attribution;
use App\Modules\Marketing\MarketingWorkflow;
use App\Modules\Marketing\Models\AudienceSegment;
use App\Modules\Marketing\Models\Campaign;
use App\Modules\Marketing\Models\EmailCampaign;
use App\Modules\Marketing\Models\EmailCampaignRecipient;
use App\Modules\Marketing\Models\EmailDeliveryEvent;
use App\Modules\Marketing\Models\LandingPage;
use App\Modules\Marketing\Models\NewsletterSubscriber;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Development fixtures for marketing and Insights (Sprint 6 §58). Never in production.
 *
 *   php artisan marketing:fixtures           Creates, through the real workflows: a verified fixture
 *                                            author, two published sample articles and one in review,
 *                                            a campaign with a published landing page, a segment, a
 *                                            draft email campaign with a test delivery event,
 *                                            subscribed, pending, unsubscribed and suppressed readers,
 *                                            a marketing-attributed enquiry and some page views.
 *   php artisan marketing:fixtures --remove  Removes every row it created.
 *
 * Every name starts "[DEV FIXTURE]", every address uses the reserved example.test domain, no
 * real organisation appears as a customer, nothing is sent, and every analytics row it causes is
 * marked is_fixture so reports exclude it: synthetic figures never mix with real measurement.
 * Fixture articles and landing pages are never public in production (model scopes), and the
 * twelve editorial drafts are never touched.
 */
class MarketingFixtures extends Command
{
    protected $signature = 'marketing:fixtures {--remove}';

    protected $description = 'Create or remove clearly labelled marketing development fixtures (not available in production)';

    public const PREFIX = '[DEV FIXTURE] ';

    private const AUTHOR = 'dev-fixture-sample-author';

    public function handle(): int
    {
        if (app()->isProduction()) {
            $this->error('Marketing fixtures are never created in production.');

            return self::FAILURE;
        }
        if ($this->option('remove')) {
            $counts = $this->remove();
            $this->info('Marketing fixtures removed: '.collect($counts)->filter()->map(fn ($n, $k) => "{$n} {$k}")->implode(', ').'.');

            return self::SUCCESS;
        }
        if (Campaign::query()->where('is_fixture', true)->exists() || Article::query()->where('is_fixture', true)->exists()) {
            $this->warn('Marketing fixtures already exist. Run with --remove first.');

            return self::FAILURE;
        }

        $actor = User::role(Role::SuperAdministrator->value)->orderBy('id')->firstOrFail();
        auth()->setUser($actor);
        config(['whizzonby.enquiries.send_acknowledgement' => false]);

        DB::transaction(function () use ($actor) {
            $this->articles($actor);
            [$campaign, $segment] = $this->campaign($actor);
            $this->subscribersAndEmail($campaign, $segment);
            $this->attributedEnquiry($campaign);
            foreach (['/', '/services/cloud-devops', '/insights', '/campaigns/dev-fixture-cloud-cost-review'] as $path) {
                AnalyticsEvent::query()->insert(['event' => 'page_view', 'path' => $path, 'utm_campaign' => 'dev-fixture-cloud-cost-review',
                    'utm_medium' => 'email', 'utm_source' => 'dev-fixture', 'is_fixture' => true, 'created_at' => now()]);
            }
        });
        PublicContent::bump();

        $this->info('Marketing fixtures created (nothing sent; analytics fixtures are excluded from every report).');
        $this->line('Remove them with: php artisan marketing:fixtures --remove');

        return self::SUCCESS;
    }

    private function articles(User $actor): void
    {
        $author = new Author;
        $author->fill(['slug' => self::AUTHOR, 'display_name' => self::PREFIX.'Sample Engineering Team', 'is_organisation' => true,
            'biography' => 'Development fixture author. Not a real person or team.'])->save();
        $author->forceFill(['is_public' => true, 'verified_at' => now(), 'verified_by' => $actor->id, 'is_fixture' => true])->saveQuietly();
        $cloud = Topic::query()->where('slug', 'cloud-and-devops')->first() ?? Topic::query()->firstOrCreate(['slug' => 'cloud-and-devops'], ['title' => 'Cloud and DevOps']);
        $software = Topic::query()->where('slug', 'software-engineering')->first() ?? $cloud;

        $body = [
            ['type' => 'paragraph', 'html' => 'This is <strong>development fixture text</strong> used to show how a technical article is laid out. It is not for publication.'],
            ['type' => 'heading', 'level' => 2, 'text' => 'Why repeatable deployments matter'],
            ['type' => 'paragraph', 'html' => 'Fixture paragraph explaining a concept, with an <a href="/services/cloud-devops">internal link</a>.'],
            ['type' => 'list', 'ordered' => false, 'items' => ['Build once and promote the same artefact.', 'Keep configuration out of the code.', 'Make rollbacks one step.']],
            ['type' => 'heading', 'level' => 2, 'text' => 'A minimal pipeline'],
            ['type' => 'code', 'language' => 'yaml', 'code' => "jobs:\n  test:\n    runs-on: ubuntu-latest\n    steps:\n      - uses: actions/checkout@v4\n      - run: npm ci && npm test"],
            ['type' => 'heading', 'level' => 3, 'text' => 'Choosing checks'],
            ['type' => 'table', 'caption' => 'Fixture table: checks and when they run', 'header' => ['Check', 'When'], 'rows' => [['Unit tests', 'Every change'], ['Browser tests', 'Before release']]],
            ['type' => 'callout', 'variant' => 'limitation', 'title' => 'Limitations', 'html' => 'Fixture callout showing how limitations are presented.'],
            ['type' => 'cta', 'text' => 'Fixture call to action.', 'label' => 'Discuss your delivery pipeline', 'href' => '/contact?service=cloud-devops'],
        ];
        $wf = app(ArticleWorkflow::class);
        foreach ([
            ['dev-fixture-sample-technical-article', 'Sample technical article: repeatable deployments', $cloud, true, 'publish'],
            ['dev-fixture-sample-practical-guide', 'Sample practical guide: planning a modernisation', $software, false, 'publish'],
            ['dev-fixture-sample-article-in-review', 'Sample article awaiting editorial review', $cloud, false, 'review'],
        ] as [$slug, $title, $topic, $featured, $step]) {
            $a = new Article;
            $a->fill(['title' => self::PREFIX.$title, 'slug' => $slug, 'summary' => 'Development fixture article showing the layout of Insights pages. Not for publication.',
                'article_type' => $step === 'publish' && $featured ? 'technical_article' : 'practical_guide', 'primary_topic_id' => $topic->id, 'author_id' => $author->id,
                'body' => $body, 'tags' => ['fixture'], 'is_featured' => $featured,
                'references' => [['title' => 'Example reference (fixture)', 'publisher' => 'Example', 'url' => 'https://example.com/', 'accessed_on' => '2026-12-01']]])->save();
            $a->forceFill(['is_fixture' => true])->saveQuietly();
            $a->topics()->sync(array_unique([$topic->id, $cloud->id]));
            $wf->submitForReview($a->refresh(), $actor, 'Fixture submission');
            if ($step === 'publish') {
                $wf->approve($a->refresh(), $actor, 'Fixture approval');
                $wf->publish($a->refresh(), $actor);
            }
        }
    }

    /** @return array{0:Campaign,1:AudienceSegment} */
    private function campaign(User $actor): array
    {
        $campaign = new Campaign;
        $campaign->forceFill([
            'name' => self::PREFIX.'Cloud cost review campaign', 'slug' => 'dev-fixture-cloud-cost-review', 'channel' => 'email',
            'objective' => 'Development fixture: exercises campaign screens and attribution.', 'audience' => 'Fixture audience',
            'status' => 'active', 'tracking' => ['utm_campaign' => 'dev-fixture-cloud-cost-review'], 'is_fixture' => true,
        ])->save();

        $page = new LandingPage;
        $page->fill(['slug' => 'dev-fixture-cloud-cost-review', 'marketing_campaign_id' => $campaign->id, 'title' => self::PREFIX.'Cloud cost review',
            'audience_label' => 'Development fixture', 'indexable' => false,
            'content' => [
                'hero' => ['eyebrow' => 'Development fixture', 'headline' => self::PREFIX.'Get your cloud costs under control', 'intro' => 'Fixture introduction for a campaign landing page. Not for publication.'],
                'problem' => ['heading' => 'The challenge', 'html' => '<p>Fixture text describing a problem the audience recognises.</p>'],
                'capabilities' => ['heading' => 'How we can help', 'items' => [['title' => 'Cost visibility', 'text' => 'Fixture capability text.'], ['title' => 'Right-sizing', 'text' => 'Fixture capability text.']]],
                'approach' => ['heading' => 'Our approach', 'steps' => [['title' => 'Measure', 'text' => 'Fixture step.'], ['title' => 'Reduce', 'text' => 'Fixture step.'], ['title' => 'Keep it low', 'text' => 'Fixture step.']]],
                'experience' => ['heading' => null, 'case_study_slugs' => []],
                'faqs' => [['question' => 'Is this a real offer?', 'answer' => 'No. This is a development fixture.']],
                'cta' => ['heading' => 'Discuss a cost review', 'text' => 'Fixture call to action text.', 'label' => 'Request a review'],
            ]])->save();
        $page->forceFill(['is_fixture' => true])->saveQuietly();
        $wf = app(MarketingWorkflow::class);
        $wf->submitPage($page->refresh(), $actor);
        $wf->approvePage($page->refresh(), $actor);
        $wf->publishPage($page->refresh(), $actor);

        $segment = new AudienceSegment;
        $segment->forceFill(['name' => self::PREFIX.'Cloud readers', 'rules' => ['topics' => ['cloud-and-devops']], 'is_fixture' => true])->save();

        return [$campaign, $segment];
    }

    private function subscribersAndEmail(Campaign $campaign, AudienceSegment $segment): void
    {
        $subs = [];
        foreach ([['subscribed', ['cloud-and-devops']], ['pending', []], ['unsubscribed', ['cybersecurity']], ['suppressed', []]] as $i => [$status, $topics]) {
            $s = new NewsletterSubscriber;
            $s->forceFill([
                'email' => 'dev-fixture-reader-'.($i + 1).'@example.test', 'first_name' => 'Fixture', 'topics' => $topics, 'status' => $status,
                'source' => 'newsletter_page', 'consent_at' => now(), 'consent_text_version' => 'dev-fixture', 'privacy_notice_version' => 'dev-fixture',
                'confirmed_at' => $status === 'pending' ? null : now(), 'unsubscribed_at' => in_array($status, ['unsubscribed', 'suppressed'], true) ? now() : null, 'is_fixture' => true,
            ])->save();
            if ($status === 'suppressed') {
                Suppression::record($s->email, 'marketing', self::PREFIX.'Suppressed reader');
            }
            $subs[$status] = $s;
        }

        $email = new EmailCampaign;
        $email->forceFill([
            'name' => self::PREFIX.'Insights digest', 'kind' => 'insights_digest', 'template' => 'insights_digest',
            'subject' => self::PREFIX.'New articles', 'preview_text' => 'Fixture preview text', 'sender_name' => 'Whizzonby', 'status' => 'draft',
            'audience_segment_id' => $segment->id, 'marketing_campaign_id' => $campaign->id, 'is_fixture' => true,
            'content' => ['intro' => 'Fixture introduction.', 'sections' => [['heading' => 'Fixture section', 'html' => 'Fixture text.']],
                'article_slugs' => ['dev-fixture-sample-technical-article'], 'cta' => ['label' => 'Read more', 'path' => '/insights'], 'closing' => 'Fixture closing.'],
        ])->save();
        // A test delivery event, as SES would report it (nothing is sent).
        $r = new EmailCampaignRecipient;
        $r->forceFill(['email_campaign_id' => $email->id, 'newsletter_subscriber_id' => $subs['subscribed']->id, 'status' => 'delivered',
            'provider_message_id' => 'dev-fixture-message-1', 'attempts' => 1, 'queued_at' => now(), 'accepted_at' => now(), 'delivered_at' => now()])->save();
        $e = new EmailDeliveryEvent;
        $e->forceFill(['provider' => 'ses', 'provider_event_id' => 'dev-fixture-event-1', 'event_type' => 'delivery', 'provider_message_id' => 'dev-fixture-message-1',
            'email_campaign_recipient_id' => $r->id, 'occurred_at' => now(), 'is_fixture' => true])->save();
    }

    private function attributedEnquiry(Campaign $campaign): void
    {
        $data = ['full_name' => self::PREFIX.'Marketing enquirer', 'organisation' => self::PREFIX.'Example Organisation', 'email' => 'dev-fixture-enquirer@example.test',
            'country' => 'GB', 'category' => 'cloud-devops', 'description' => 'Development fixture enquiry attributed to the fixture campaign.', 'privacy_acknowledged' => true,
            'campaign' => 'dev-fixture-cloud-cost-review',
            'attribution' => ['last_touch' => ['utm_source' => 'dev-fixture', 'utm_medium' => 'email', 'utm_campaign' => 'dev-fixture-cloud-cost-review', 'landing_path' => '/campaigns/dev-fixture-cloud-cost-review']]];
        $result = app(EnquiryService::class)->submit($data, hash('sha256', 'dev-fixture'), null, fn (Enquiry $e) => app(Attribution::class)->apply($e, $data));
        // The conversion it triggered is fixture data too.
        AnalyticsEvent::query()->where('dedupe_key', 'enquiry:'.$result['enquiry']->id)->update(['is_fixture' => true]);
    }

    /** @return array<string,int> */
    private function remove(): array
    {
        return DB::transaction(function () {
            $articleIds = Article::query()->where('is_fixture', true)->pluck('id');
            DB::table('articles')->whereIn('id', $articleIds)->update(['live_version_id' => null, 'approved_version_id' => null]);
            DB::table('article_events')->whereIn('article_id', $articleIds)->delete();
            DB::table('article_versions')->whereIn('article_id', $articleIds)->delete();
            // Suppressions for fixture addresses, including ones written by the real unsubscribe flow.
            $fixtureHashes = NewsletterSubscriber::query()->where('is_fixture', true)->pluck('email')
                ->push('dev-fixture-screenshot@example.test')->map(fn ($e) => Suppression::hash($e))->all();
            $enquiryIds = Enquiry::query()->where('email', 'like', 'dev-fixture-%@example.test')->where('full_name', 'like', '[DEV FIXTURE]%')->pluck('id');
            $counts = [
                'articles' => DB::table('articles')->whereIn('id', $articleIds)->delete(),
                'authors' => Author::query()->where('slug', self::AUTHOR)->delete(),
                'delivery events' => EmailDeliveryEvent::query()->where('is_fixture', true)->delete(),
                'email campaigns' => EmailCampaign::query()->where('is_fixture', true)->delete(),
                'segments' => AudienceSegment::query()->where('is_fixture', true)->delete(),
                'landing pages' => LandingPage::query()->where('is_fixture', true)->delete(),
                'subscribers' => NewsletterSubscriber::query()->where('is_fixture', true)->delete(),
                'suppressions' => DB::table('crm_suppressions')->where(fn ($q) => $q->where('reason', 'like', '[DEV FIXTURE]%')->orWhereIn('email_hash', $fixtureHashes))->delete(),
                'enquiries' => DB::table('enquiries')->whereIn('id', $enquiryIds)->delete(),
                'campaigns' => Campaign::query()->where('is_fixture', true)->delete(),
                'analytics events' => AnalyticsEvent::query()->where('is_fixture', true)->delete(),
                'analytics days' => DB::table('analytics_daily')->where('is_fixture', true)->delete(),
            ];
            PublicContent::bump();

            return $counts;
        });
    }
}

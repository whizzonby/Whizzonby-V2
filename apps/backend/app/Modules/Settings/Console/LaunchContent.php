<?php

namespace App\Modules\Settings\Console;

use App\Modules\Content\MediaUploader;
use App\Modules\Content\Models\MediaAsset;
use App\Modules\Content\Models\NavigationItem;
use App\Modules\Content\Models\Service;
use App\Modules\Content\PublicContent;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Role;
use App\Modules\Insights\ArticleWorkflow;
use App\Modules\Insights\Models\Article;
use App\Modules\Insights\Models\Author;
use App\Modules\Portfolio\Models\Industry;
use App\Modules\Procurement\CapabilityStatements;
use App\Modules\Procurement\Enums\StatementStatus;
use App\Modules\Procurement\Models\CapabilityStatement;
use App\Modules\Procurement\Models\CapabilityStatementTemplate;
use App\Modules\Settings\Models\SiteSetting;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Sets up the launch content on a fresh production database (after migrate and the content
 * seeders), reproducing what the owner approved in development on 31 December 2026:
 *
 *   1. company settings from database/launch/settings.json (verified and published as approved);
 *   2. the "Whizzonby Engineering" author, verified on the owner's instruction;
 *   3. 12 licensed cover photos imported into the media library (public, credited);
 *   4. the 12 Insights articles published with their covers;
 *   5. Insights shown in the header and footer navigation;
 *   6. the 13 company policies approved and published;
 *   7. the Corporate Capability Statement and Technology Partnership Profile approved and published.
 *
 * Idempotent: anything already done is skipped. Contains no development fixtures or test data.
 *
 *   php artisan whizzonby:launch-content --admin=hello@whizzonby.com
 */
class LaunchContent extends Command
{
    protected $signature = 'whizzonby:launch-content {--admin= : Email of the super administrator who approves and publishes} {--dry-run}';

    protected $description = 'Set up the approved launch content (company settings, articles, policies, capability statements)';

    /** article slug => [photo file, alt text, photographer, Unsplash id] */
    private const COVERS = [
        'modernising-legacy-software-without-disrupting-business-operations' => ['transformation-workshop.jpg', 'A team arranging sticky notes on a glass wall during a workshop', 'Vitaly Gariev', 'TSyD0nGc0Bs'],
        'what-production-ready-software-architecture-really-requires' => ['code-on-screens.jpg', "Source code displayed across computer monitors at a developer's desk", 'Jakub Żerdzicki', 'v-jFS1AsHXo'],
        'practical-guide-to-aws-infrastructure-cost-optimisation' => ['data-centre.jpg', 'Rows of white server cabinets in a data centre', 'Tony Marinescu', 'fImCPTZ026U'],
        'building-reliable-ci-cd-pipelines-for-growing-organisations' => ['collaboration-session.jpg', 'A small team working together at a table with a presenter at a board', 'Sable Flow', 'T74mVg__F_k'],
        'secure-software-development-from-architecture-to-deployment' => ['security-engineer.jpg', 'An engineer at a workstation with several monitors showing terminal output', 'Esten Erbol', 'Nm_hDwuVtcw'],
        'protecting-business-web-applications-against-common-security-risks' => ['infrastructure-engineer.jpg', 'An engineer working on server equipment in a rack', 'Valentin Lacoste', 'ufT32_VFS-I'],
        'where-artificial-intelligence-creates-practical-business-value' => ['data-analysis-discussion.jpg', 'Two colleagues reviewing charts on a laptop', 'Vitaly Gariev', 'OZnnv0FCA6Y'],
        'designing-responsible-ai-systems-for-financial-risk-and-fraud-detection' => ['consultation-meeting.jpg', 'Colleagues in discussion around a meeting table in a bright office', 'Vitaly Gariev', 'Cnsh9WwhVCw'],
        'approaching-digital-transformation-without-unnecessary-complexity' => ['planning-workshop.jpg', 'Colleagues reviewing ideas on sticky notes during a planning session', 'Vitaly Gariev', 'euNzbqwIIUI'],
        'designing-accessible-and-secure-public-sector-digital-services' => ['team-discussion.jpg', 'A group of professionals in conversation in a modern office', 'Vitaly Gariev', '5V6KbvRcnV8'],
        'building-digital-solutions-for-low-connectivity-environments' => ['mobile-app-testing.jpg', 'A person holding a smartphone in front of a laptop showing code', 'Fahim Muntashir', 'v-FOvoL3onk'],
        'working-with-specialist-technology-engineering-partners' => ['video-call-workspace.jpg', 'A laptop showing a video call beside a houseplant', 'Compagnons', 'eTgMFFzroGc'],
    ];

    public function handle(): int
    {
        $actor = $this->option('admin')
            ? User::query()->where('email', $this->option('admin'))->first()
            : User::role(Role::SuperAdministrator->value)->orderBy('id')->first();
        if ($actor === null || ! $actor->hasRole(Role::SuperAdministrator->value)) {
            $this->error('Create the super administrator first (php artisan whizzonby:create-admin) and pass --admin=<email>.');

            return self::FAILURE;
        }
        auth()->setUser($actor);
        $dry = (bool) $this->option('dry-run');
        $note = "Published on the owner's instruction for the production launch.";

        // 1. Company settings.
        $settings = json_decode((string) file_get_contents(database_path('launch/settings.json')), true, flags: JSON_THROW_ON_ERROR)['settings'];
        foreach ($settings as $row) {
            $s = SiteSetting::query()->firstOrNew(['group' => $row['group'], 'key' => $row['key']]);
            if ($s->exists && $s->value === $row['value'] && (bool) $s->is_verified === $row['verified'] && (bool) $s->is_public === $row['public']) {
                continue;
            }
            $this->line("setting {$row['group']}.{$row['key']}");
            if (! $dry) {
                $s->value = $row['value'];
                $s->save(); // a changed value is unverified until the next, separate step
                $s->forceFill(['is_verified' => $row['verified'], 'is_public' => $row['public']])->save();
            }
        }

        // 2. Author.
        $author = Author::query()->where('slug', 'whizzonby-engineering')->first();
        if ($author === null) {
            $this->error('Run the content seeders first (php artisan db:seed --force; ContentSeeder; PortfolioSeeder).');

            return self::FAILURE;
        }
        if (! $author->isVisible() && ! $dry) {
            $author->forceFill(['is_public' => true, 'verified_at' => now(), 'verified_by' => $actor->id])->saveQuietly();
        }

        // 3–4. Covers and articles.
        $wf = app(ArticleWorkflow::class);
        foreach (self::COVERS as $slug => [$file, $alt, $creator, $id]) {
            $a = Article::query()->where('slug', $slug)->first();
            if ($a === null || $a->live_version_id !== null) {
                continue;
            }
            $this->line("article {$slug}");
            if ($dry) {
                continue;
            }
            $asset = MediaAsset::query()->where('original_filename', $file)->where('visibility', MediaAsset::VISIBILITY_PUBLIC)->first()
                ?? app(MediaUploader::class)->store(base_path('../web/public/images/photos/'.$file), [
                    'visibility' => MediaAsset::VISIBILITY_PUBLIC, 'alt_text' => $alt, 'creator' => $creator,
                    'source_url' => 'https://unsplash.com/photos/'.$id, 'licence' => 'Unsplash License', 'licence_url' => 'https://unsplash.com/license',
                ]);
            $a->featured_media_id = $asset->id;
            $a->save();
            $wf->submitForReview($a->refresh(), $actor, $note);
            $wf->approve($a->refresh(), $actor, $note);
            $wf->publish($a->refresh(), $actor);
        }

        // 5. Navigation.
        if (! $dry) {
            // Menus are looked up by key: their ids differ between databases.
            $header = DB::table('navigation_menus')->where('key', 'header')->value('id');
            $footer = DB::table('navigation_menus')->where('key', 'footer')->value('id');
            if ($header !== null) {
                NavigationItem::query()->where('navigation_menu_id', $header)->whereNull('parent_id')->where('url', '/insights')->update(['is_visible' => true]);
            }
            if ($footer !== null && ! NavigationItem::query()->where('navigation_menu_id', $footer)->where('url', '/insights')->exists()) {
                $after = (int) NavigationItem::query()->where('navigation_menu_id', $footer)->where('url', '/partnerships')->value('sort_order');
                (new NavigationItem)->forceFill(['navigation_menu_id' => $footer, 'parent_id' => null, 'label' => 'Insights', 'link_type' => 'url',
                    'url' => '/insights', 'sort_order' => $after + 1, 'is_visible' => true, 'open_in_new_tab' => false])->save();
            }
        }

        // 6. Policies.
        $this->call('procurement:policy-documents', $dry ? ['--dry-run' => true] : ['--approve-and-publish' => true]);

        // 7. Capability statements.
        $this->statements($actor, $dry);

        PublicContent::bump();
        $this->info($dry ? 'Dry run complete: nothing changed.' : 'Launch content is in place.');

        return self::SUCCESS;
    }

    private function statements(User $actor, bool $dry): void
    {
        $common = [
            'contact_setting' => 'general_email',
            'methodology' => 'We work in short, transparent phases: discovery to understand needs and constraints, iterative delivery with regular demonstrations, and a planned handover or ongoing support. Every change is version-controlled, peer-reviewed and covered by automated tests before release, and deployments are automated and repeatable.',
            'security_quality' => 'Security and accessibility are built in from design to operation: multi-factor authentication and role-based access control, encryption in transit and at rest, audit logging, dependency and secret scanning, and WCAG 2.2 AA as our accessibility target. Our information security, data protection, accessibility and quality policies are available on request. Whizzonby does not currently hold ISO 27001, ISO 9001 or Cyber Essentials certification.',
        ];
        $specs = [
            ['corporate', 'Corporate Capability Statement', 'corporate-capability-statement', 'Procurement teams, institutional buyers and prospective clients',
                'Whizzonby is a UK technology consulting and engineering company. We design, build, secure and operate software, cloud and data systems for organisations in the United Kingdom, West Africa and international development programmes, combining hands-on engineering with practical, independent advice.', 'public'],
            ['technology-partnership', 'Technology Partnership Profile', 'technology-partnership-profile', 'Prime contractors and technology partners considering subcontracting or teaming',
                "Whizzonby is a specialist engineering partner for prime contractors and technology firms. We take on clearly scoped software, cloud, security and data workstreams, work inside our partners' delivery processes and governance, and hand over well-documented, maintainable systems.", 'on_request'],
        ];
        $svc = Service::query()->published()->orderBy('display_order')->pluck('id')->values();
        $ind = Industry::query()->published()->orderBy('display_order')->pluck('id')->values();
        $flow = app(CapabilityStatements::class);
        foreach ($specs as [$tpl, $title, $slug, $audience, $positioning, $visibility]) {
            $s = CapabilityStatement::query()->where('slug', $slug)->first();
            if ($s?->status === StatementStatus::Published) {
                continue;
            }
            $this->line("capability statement {$slug}");
            if ($dry) {
                continue;
            }
            if ($s === null) {
                $s = new CapabilityStatement;
                $s->fill(['capability_statement_template_id' => CapabilityStatementTemplate::query()->where('key', $tpl)->value('id'),
                    'title' => $title, 'slug' => $slug, 'intended_audience' => $audience, 'positioning' => $positioning, 'library_visibility' => $visibility] + $common)->save();
                $s->services()->sync($svc->mapWithKeys(fn ($id, $i) => [$id => ['sort_order' => $i]])->all());
                $s->industries()->sync($ind->mapWithKeys(fn ($id, $i) => [$id => ['sort_order' => $i]])->all());
            }
            if (in_array($s->refresh()->status, [StatementStatus::Draft, StatementStatus::NeedsReview, StatementStatus::Withdrawn], true)) {
                $flow->submit($s, $actor);
            }
            if ($s->refresh()->status === StatementStatus::InReview) {
                $flow->approve($s, $actor);
            }
            if ($s->refresh()->status === StatementStatus::Approved) {
                $flow->publish($s, $actor);
            }
        }
    }
}

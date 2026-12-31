<?php

use App\Modules\BusinessDevelopment\Models\CommercialOpportunity;
use App\Modules\BusinessDevelopment\Models\Contact;
use App\Modules\BusinessDevelopment\Models\Organisation;
use App\Modules\BusinessDevelopment\PipelineWorkflow;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Role;
use App\Modules\Insights\ArticleWorkflow;
use App\Modules\Insights\Models\Article;
use App\Modules\Insights\Models\Author;
use App\Modules\Insights\Models\Topic;
use App\Modules\Portfolio\Models\PortfolioRecord;
use App\Modules\Portfolio\Models\Project;
use App\Modules\Portfolio\Models\Technology;
use App\Modules\Portfolio\PublicationWorkflow;
use App\Modules\Portfolio\TechnologyCategory;
use App\Modules\Procurement\DocumentStorage;
use App\Modules\Procurement\DocumentWorkflow;
use App\Modules\Procurement\Models\ProcurementDocument;
use App\Modules\Settings\Models\SiteSetting;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/*
| Feature tests run against PostgreSQL (database `whizzonby_test`) in a transaction per test.
| Structural seed data (roles, permissions, menus) is loaded for every feature test.
*/
pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->beforeEach(function () {
        $this->seed(DatabaseSeeder::class);
    })
    ->in('Feature');

pest()->extend(TestCase::class)->in('Unit');

/** Creates an active administrator with the given built-in role. */
function admin(Role $role = Role::SuperAdministrator, array $attributes = []): User
{
    return User::factory()->withRole($role->value)->create($attributes);
}

/**
 * Sprint 3: a project that satisfies every approval condition (verified evidence, permissions,
 * a technology), still in Draft. Pass $publish to run it through the real workflow.
 *
 * @param  array<string,mixed>  $attributes
 */
function portfolioProject(array $attributes = [], bool $publish = false, ?User $actor = null): Project
{
    $slug = $attributes['slug'] ?? 'project-'.Str::lower(Str::random(8));
    $technology = Technology::query()->firstOrCreate(
        ['slug' => 'laravel'], ['name' => 'Laravel', 'category' => TechnologyCategory::Backend],
    );
    $project = Project::query()->create($attributes + [
        'title' => 'Project '.$slug, 'slug' => $slug,
        'classification' => 'internal_product', 'implementation_status' => 'implemented',
        'summary' => 'An approved summary of '.$slug, 'overview' => '<p>Overview of '.$slug.'</p>',
        'role_summary' => 'Designed and built the platform.',
        'ownership' => 'Owned by Whizzonby.', 'engineering_contribution' => 'All engineering.',
        'deployment_details' => 'Deployed and confirmed.', 'internal_notes' => 'SECRET-INTERNAL-NOTE',
        'permission_publish' => true,
    ]);
    $project->technologies()->sync([$technology->id]);
    $evidence = $project->evidence()->create(['type' => 'repository', 'title' => 'Repo', 'reference' => 'https://git.example.test/private-repo']);
    $evidence->forceFill(['verified_at' => now()])->save();

    if ($publish) {
        $actor ??= admin();
        $workflow = app(PublicationWorkflow::class);
        $workflow->submit($project, $actor);
        $workflow->approve($project, $actor);
        $workflow->publish($project, $actor);
    }

    return $project->refresh();
}

/** Runs a draft record through submit, approve and publish. */
function publishRecord(PortfolioRecord $record, ?User $actor = null): void
{
    $actor ??= admin();
    $workflow = app(PublicationWorkflow::class);
    $workflow->submit($record, $actor);
    $workflow->approve($record, $actor);
    $workflow->publish($record, $actor);
}

/** A user with MFA already set up, so panel tests aren't redirected to MFA setup. */
function adminWithMfa(Role $role = Role::SuperAdministrator): User
{
    $user = admin($role);
    $user->forceFill([
        'app_authentication_secret' => 'JBSWY3DPEHPK3PXP',
        'app_authentication_recovery_codes' => ['test-recovery-code'],
    ])->saveQuietly();

    return $user->refresh();
}

/*
| Sprint 4: procurement helpers.
*/

/** A minimal, valid PDF (no active content). $extra is inserted into the body, e.g. to test rejections. */
function tinyPdf(string $extra = ''): string
{
    return "%PDF-1.4\n1 0 obj\n<< /Type /Catalog /Pages 2 0 R >>\nendobj\n2 0 obj\n<< /Type /Pages /Kids [3 0 R] /Count 1 >>\nendobj\n"
        ."3 0 obj\n<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] {$extra}>>\nendobj\ntrailer\n<< /Root 1 0 R >>\n%%EOF\n";
}

/** Writes PDF bytes to a temporary file and returns its path. */
function tinyPdfFile(string $extra = ''): string
{
    $path = tempnam(sys_get_temp_dir(), 'pdf');
    file_put_contents($path, tinyPdf($extra));

    return $path;
}

/**
 * A procurement document with one version. $state: 'draft' (quarantined upload), 'cleared',
 * 'approved' or 'published' (run through the real workflow).
 *
 * @param  array<string,mixed>  $attributes
 * @param  array<string,mixed>  $versionAttributes
 */
function procurementDocument(array $attributes = [], string $state = 'published', array $versionAttributes = [], ?User $actor = null): ProcurementDocument
{
    $actor ??= admin();
    $slug = $attributes['slug'] ?? 'doc-'.Str::lower(Str::random(8));
    $doc = new ProcurementDocument;
    $doc->forceFill($attributes + [
        'title' => 'Document '.$slug, 'slug' => $slug, 'description' => 'Description of '.$slug,
        'category' => 'corporate', 'visibility' => 'public',
    ])->save();

    $version = app(DocumentStorage::class)->storeUpload($doc, tinyPdfFile(), $versionAttributes + [
        'version_label' => '1.0', 'issue_date' => today()->subDay(), 'change_summary' => 'First issue',
    ], $actor);

    $workflow = app(DocumentWorkflow::class);
    if ($state !== 'draft') {
        $workflow->recordSecurityReview($version, $actor, true, 'Opened in an isolated viewer; no active content.');
    }
    if (in_array($state, ['approved', 'published'], true)) {
        $workflow->submit($version, $actor);
        $workflow->approve($version, $actor);
    }
    if ($state === 'published') {
        $workflow->publish($version, $actor);
    }

    return $doc->refresh();
}

/*
| Sprint 5: CRM and commercial helpers.
*/

/** Marks the company facts that commercial documents need as verified (test values only). */
function verifiedCompanyFacts(): void
{
    foreach ([['legal', 'legal_name', '[TEST] Example Ltd'], ['legal', 'company_number', '00000000'], ['company', 'website', 'https://example.test'],
        ['contact', 'general_email', 'hello@example.test'], ['branding', 'brand_name', 'Whizzonby']] as [$g, $k, $v]) {
        $s = SiteSetting::query()->where(['group' => $g, 'key' => $k])->first() ?? new SiteSetting(['group' => $g, 'key' => $k]);
        $s->value = $v;
        $s->save();
        $s->forceFill(['is_verified' => true, 'is_public' => true])->save();
    }
}

/** @param array<string,mixed> $attributes */
function crmOrganisation(array $attributes = []): Organisation
{
    $o = new Organisation;
    $o->fill($attributes + ['name' => '[TEST] Org '.Str::random(5), 'organisation_type' => 'local_authority', 'relationship_status' => 'prospect']);
    $o->save();

    return $o;
}

/** @param array<string,mixed> $attributes */
function crmContact(array $attributes = []): Contact
{
    $c = new Contact;
    $c->fill($attributes + ['first_name' => 'Test', 'last_name' => 'Person', 'email' => 'person-'.Str::lower(Str::random(6)).'@example.test',
        'source' => 'direct_introduction', 'purpose' => 'Discussing a potential engagement']);
    $c->save();

    return $c;
}

/** @param array<string,mixed> $attributes */
function crmOpportunity(array $attributes = [], ?User $actor = null): CommercialOpportunity
{
    return app(PipelineWorkflow::class)->create($actor ?? admin(), $attributes + [
        'title' => '[TEST] Opportunity', 'opportunity_type' => 'software_development',
    ]);
}

/*
| Sprint 6: Insights helpers.
*/

/** A verified, public author (organisational byline by default). */
function insightsAuthor(array $attributes = []): Author
{
    $attributes += ['display_name' => '[TEST] Whizzonby Engineering', 'is_organisation' => true];
    $a = Author::query()->where('slug', Str::slug($attributes['display_name']))->first()
        ?? new Author;
    $a->fill($attributes);
    $a->save();
    $a->forceFill(['is_public' => true, 'verified_at' => now()])->saveQuietly();

    return $a;
}

function insightsTopic(string $slug = 'cloud-and-devops', string $title = 'Cloud and DevOps'): Topic
{
    return Topic::query()->firstOrCreate(['slug' => $slug], ['title' => $title]);
}

/** A draft article ready for review. */
function insightsArticle(array $attributes = []): Article
{
    $a = new Article;
    $a->fill($attributes + [
        'title' => '[TEST] Building reliable pipelines', 'summary' => 'How to build pipelines that teams trust.',
        'article_type' => 'technical_article', 'primary_topic_id' => insightsTopic()->id, 'author_id' => insightsAuthor()->id,
        'body' => [['type' => 'heading', 'data' => ['text' => 'Why it matters', 'level' => 2]], ['type' => 'paragraph', 'data' => ['html' => '<p>Reliable pipelines reduce risk.</p>']]],
    ]);
    $a->save();

    return $a;
}

/** Runs an article through review, approval and publication. */
function publishArticle(Article $a, ?User $actor = null): Article
{
    $actor ??= admin();
    $wf = app(ArticleWorkflow::class);
    $wf->submitForReview($a->refresh(), $actor);
    $wf->approve($a->refresh(), $actor);
    $wf->publish($a->refresh(), $actor);

    return $a->refresh();
}

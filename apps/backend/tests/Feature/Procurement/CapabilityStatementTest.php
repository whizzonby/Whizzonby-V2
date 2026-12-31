<?php

use App\Modules\Content\Models\Service;
use App\Modules\Identity\Role;
use App\Modules\Portfolio\PublicationWorkflow;
use App\Modules\Procurement\CapabilityStatements;
use App\Modules\Procurement\Enums\StatementStatus;
use App\Modules\Procurement\Enums\VerificationStatus;
use App\Modules\Procurement\Enums\VersionStatus;
use App\Modules\Procurement\Models\CapabilityStatement;
use App\Modules\Procurement\Models\CapabilityStatementTemplate;
use App\Modules\Procurement\Models\CapabilityStatementVersion;
use App\Modules\Procurement\Models\SupplierCredential;
use App\Modules\Procurement\Pdf\PdfRenderer;
use App\Modules\Settings\Models\SiteSetting;
use Database\Seeders\ContentSeeder;
use Database\Seeders\ProcurementSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/*
| Sprint 4 §22–§24: capability statement generation, approved-data selection, watermarking,
| immutability and integrity checks.
*/

beforeEach(function () {
    Storage::fake('procurement_documents');
    $this->seed([ContentSeeder::class, ProcurementSeeder::class]);
});

function companyFacts(): void
{
    test()->actingAs(admin());
    foreach ([['legal', 'legal_name', '[TEST] Example Ltd'], ['company', 'description', '[TEST] A technology consulting company.'],
        ['contact', 'procurement_email', 'bids@example.test'], ['company', 'website', 'https://example.test']] as [$g, $k, $v]) {
        $s = SiteSetting::query()->firstOrNew(['group' => $g, 'key' => $k]);
        $s->value = $v;
        $s->save();
        $s->forceFill(['is_verified' => true, 'is_public' => true])->save();
    }
}

function statement(string $template = 'corporate', array $attributes = []): CapabilityStatement
{
    $t = CapabilityStatementTemplate::query()->where('key', $template)->firstOrFail();
    $s = CapabilityStatement::query()->create($attributes + [
        'capability_statement_template_id' => $t->id, 'title' => $t->name, 'slug' => $template.'-statement',
        'positioning' => $t->focus, 'contact_setting' => 'procurement_email', 'library_visibility' => 'public',
    ]);
    $s->services()->sync(Service::query()->whereIn('slug', $t->default_service_slugs)->pluck('id'));

    return $s;
}

function statements(): CapabilityStatements
{
    return app(CapabilityStatements::class);
}

describe('approved source data', function () {
    it('blocks approval while essential company facts are missing', function () {
        $s = statement();
        $g = statements()->gather($s);
        expect($g['blockers'])->toContain('The registered legal name is not verified and published (Company Settings → Legal Information).')
            ->and(collect($g['blockers'])->contains(fn ($b) => str_contains($b, 'contact address')))->toBeTrue();

        $actor = admin();
        statements()->submit($s, $actor);
        expect(fn () => statements()->approve($s, $actor))->toThrow(ValidationException::class);
    });

    it('uses only published projects and verified, current company credentials', function () {
        companyFacts();
        $s = statement();
        $published = portfolioProject(['title' => 'Published Project', 'slug' => 'published-project'], publish: true);
        $draft = portfolioProject(['title' => 'Draft Project', 'slug' => 'draft-project']);
        $s->projects()->sync([$published->id, $draft->id]);
        $good = SupplierCredential::query()->create(['name' => 'Verified Cert', 'issuer' => 'Issuer', 'credential_type' => 'certification', 'expiry_date' => today()->addYear()]);
        $good->forceFill(['verification_status' => VerificationStatus::Verified, 'is_public' => true])->save();
        $unverified = SupplierCredential::query()->create(['name' => 'Unverified Cert', 'issuer' => 'Issuer', 'credential_type' => 'certification']);
        $s->credentials()->sync([$good->id, $unverified->id]);

        $g = statements()->gather($s);
        expect(collect($g['snapshot']['projects'])->pluck('title')->all())->toBe(['Published Project'])
            ->and(collect($g['snapshot']['credentials'])->pluck('name')->all())->toBe(['Verified Cert'])
            ->and(implode(' ', $g['blockers']))->toContain('Draft Project')->toContain('Unverified Cert')
            ->and(json_encode($g['snapshot']))->not->toContain('SECRET-INTERNAL-NOTE')->not->toContain('private-repo');
    });

    it('omits optional sections with no approved content instead of padding them', function () {
        companyFacts();
        $g = statements()->gather(statement());
        expect($g['snapshot']['projects'])->toBe([])->and($g['snapshot']['credentials'])->toBe([])
            ->and($g['omitted'])->toContain('Approved engineering experience (no published projects selected)');
    });
});

describe('rendering', function () {
    it('watermarks draft previews and never stores them', function () {
        companyFacts();
        $captured = [];
        app()->instance(PdfRenderer::class, new class($captured) extends PdfRenderer
        {
            public function __construct(private array &$captured) {}

            public function render(string $html, string $title, ?string $watermark = null): string
            {
                $this->captured[] = ['html' => $html, 'watermark' => $watermark];

                return tinyPdf();
            }
        });
        statements()->preview(statement(), admin());

        expect($captured[0]['watermark'])->toBe(CapabilityStatements::DRAFT_WATERMARK)
            ->and($captured[0]['html'])->toContain('Draft preview. Not approved for distribution.')
            ->and(Storage::disk('procurement_documents')->allFiles())->toBe([]);
    });

    it('produces a real A4 PDF with the expected title', function () {
        companyFacts();
        $pdf = statements()->preview(statement(), admin());
        expect($pdf)->toStartWith('%PDF-')->toContain('/MediaBox [0.000 0.000 595.280 841.890]')
            ->and(preg_match_all('~/Type\s*/Page(?!s)~', $pdf))->toBeGreaterThanOrEqual(1)
            ->and(strlen($pdf))->toBeGreaterThan(10000);
    });

    it('lets approvers preview but not people without capability permissions', function () {
        $s = statement();
        expect(fn () => statements()->preview($s, admin(Role::BusinessDevelopmentManager)))->toThrow(AuthorizationException::class);
        expect(statements()->preview($s, admin(Role::Administrator)))->toStartWith('%PDF-');
    });
});

describe('workflow and immutability', function () {
    it('freezes an approved, unwatermarked PDF with its source snapshot and publishes it to the library', function () {
        companyFacts();
        $actor = admin();
        $s = statement('public-sector');
        statements()->submit($s, $actor);
        $version = statements()->approve($s, $actor);

        expect($s->refresh()->status)->toBe(StatementStatus::Approved)
            ->and($version->version_label)->toBe('1.0')
            ->and($version->snapshot_sha256)->toBe(hash('sha256', json_encode($version->source_snapshot, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)))
            ->and($version->documentVersion->status)->toBe(VersionStatus::Approved)
            ->and($version->documentVersion->source)->toBe('generated');

        statements()->publish($s, $actor);
        expect($s->refresh()->status)->toBe(StatementStatus::Published);
        $docs = $this->getJson('/api/v1/procurement/documents')->assertOk()->json('data');
        expect($docs)->toHaveCount(1)->and($docs[0]['is_capability_statement'])->toBeTrue()->and($docs[0]['access'])->toBe('download');
        expect($this->getJson('/api/v1/procurement/overview')->json('data.capability_statement.slug'))->toBe($docs[0]['slug']);
    });

    it('never changes a generated version afterwards', function () {
        companyFacts();
        $actor = admin();
        $s = statement();
        statements()->submit($s, $actor);
        $v = statements()->approve($s, $actor);
        expect(fn () => $v->forceFill(['version_label' => '9.9'])->save())->toThrow(LogicException::class)
            ->and(fn () => $v->delete())->toThrow(LogicException::class);
    });

    it('keeps the published PDF while a revision is drafted, then supersedes it', function () {
        companyFacts();
        $actor = admin();
        $s = statement();
        statements()->submit($s, $actor);
        statements()->approve($s, $actor);
        statements()->publish($s, $actor);
        statements()->revise($s, $actor);
        $this->getJson('/api/v1/procurement/documents')->assertJsonCount(1, 'data')->assertJsonPath('data.0.version', '1.0');

        statements()->submit($s, $actor);
        statements()->approve($s, $actor);
        statements()->publish($s, $actor);
        $this->getJson('/api/v1/procurement/documents')->assertJsonCount(1, 'data')->assertJsonPath('data.0.version', '2.0');
        expect(CapabilityStatementVersion::query()->count())->toBe(2);
    });

    it('separates preparing, approving and publishing', function () {
        companyFacts();
        $pm = admin(Role::ProcurementManager);
        $s = statement();
        statements()->submit($s, $pm);
        expect(fn () => statements()->approve($s, $pm))->toThrow(AuthorizationException::class);
        statements()->approve($s, admin(Role::Administrator));
        statements()->publish($s, $pm);
        expect($s->refresh()->status)->toBe(StatementStatus::Published);
    });

    it('stops distribution and flags the statement when a claim it contains is withdrawn', function () {
        companyFacts();
        $actor = admin();
        $project = portfolioProject(['title' => 'Featured Project', 'slug' => 'featured-project'], publish: true, actor: $actor);
        $s = statement();
        $s->projects()->sync([$project->id]);
        statements()->submit($s, $actor);
        statements()->approve($s, $actor);
        statements()->publish($s, $actor);
        $this->getJson('/api/v1/procurement/documents')->assertJsonCount(1, 'data');

        app(PublicationWorkflow::class)->unpublish($project, $actor);

        expect($s->refresh()->status)->toBe(StatementStatus::NeedsReview)
            ->and($s->review_reason)->toContain('Featured Project');
        $this->getJson('/api/v1/procurement/documents')->assertJsonCount(0, 'data');
    });

    it('flags statements whose company facts change', function () {
        companyFacts();
        $actor = admin();
        $s = statement();
        statements()->submit($s, $actor);
        statements()->approve($s, $actor);
        statements()->publish($s, $actor);

        SiteSetting::query()->where(['group' => 'company', 'key' => 'description'])->firstOrFail()->update(['value' => 'Changed description']);
        expect($s->refresh()->status)->toBe(StatementStatus::NeedsReview);
    });
});

it('supports all seven template variants', function () {
    companyFacts();
    $keys = CapabilityStatementTemplate::query()->orderBy('display_order')->pluck('key')->all();
    expect($keys)->toBe(['corporate', 'public-sector', 'international-development', 'software-engineering', 'cloud-devops', 'cybersecurity', 'technology-partnership']);
    foreach ($keys as $key) {
        $g = statements()->gather(statement($key, ['slug' => $key.'-v']));
        expect($g['blockers'])->toBe([])->and($g['snapshot']['services'])->not->toBeEmpty();
    }
});

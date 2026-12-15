<?php

use App\Modules\Content\MediaUploader;
use App\Modules\Content\Models\MediaAsset;
use App\Modules\Content\Models\Service;
use App\Modules\Enquiries\Models\Enquiry;
use App\Modules\Identity\Role;
use App\Modules\Portfolio\MediaKind;
use App\Modules\Portfolio\Models\CaseStudy;
use App\Modules\Portfolio\Models\Industry;
use App\Modules\Portfolio\Models\PreviewToken;
use App\Modules\Portfolio\Models\Product;
use App\Modules\Portfolio\Models\Project;
use App\Modules\Portfolio\PublicationWorkflow;
use Database\Seeders\ContentSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

/*
| Sprint 3 §34, §41: the public API only ever exposes published, approved content, with
| allowlisted fields. Unpublished content must not leak through lists, detail pages, search,
| filters, related content, the sitemap, media or cached responses.
*/

beforeEach(function () {
    $this->seed(ContentSeeder::class);
    config(['whizzonby.internal_api_token' => 'test-internal-token']);
});

function attachService(Project $p, string $service, ?string $industry = null): void
{
    $p->services()->sync(Service::query()->where('slug', $service)->pluck('id'));
    if ($industry) {
        $p->industries()->sync(Industry::query()->where('slug', $industry)->pluck('id'));
    }
}

describe('unpublished content exclusion', function () {
    it('returns only published projects, and 404 for drafts', function () {
        $draft = portfolioProject(['slug' => 'draft-one']);
        $published = portfolioProject(['slug' => 'live-one'], publish: true);

        $this->getJson('/api/v1/projects')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.slug', 'live-one');
        $this->getJson('/api/v1/projects/draft-one')->assertNotFound();
        $this->getJson('/api/v1/projects/live-one')->assertOk();
    });

    it('keeps seeded candidates private', function () {
        $this->getJson('/api/v1/projects')->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/projects/udo-wedding')->assertNotFound();
        $this->getJson('/api/v1/projects?q=whizziq')->assertJsonCount(0, 'data');
    });

    it('excludes drafts from search, facets, related content and the sitemap', function () {
        // Tag first, then publish: tagging after approval would (correctly) reset the approval.
        $live = portfolioProject(['slug' => 'live', 'title' => 'Visible platform']);
        attachService($live, 'software-engineering');
        publishRecord($live->refresh());
        $draft = portfolioProject(['slug' => 'secret-draft', 'title' => 'Hidden platform']);
        attachService($draft, 'cybersecurity');

        expect(json_encode($this->getJson('/api/v1/projects?q=platform')->json()))->not->toContain('secret-draft');
        expect(array_column($this->getJson('/api/v1/projects')->json('meta.facets.service'), 'value'))->toBe(['software-engineering']);
        expect(json_encode($this->getJson('/api/v1/projects/live')->json('data.related')))->not->toContain('secret-draft');
        expect(json_encode($this->getJson('/api/v1/site/sitemap')->json(), JSON_UNESCAPED_SLASHES))->toContain('/our-work/live')->not->toContain('secret-draft');
    });

    it('removes a project from cached responses as soon as it is unpublished', function () {
        $project = portfolioProject(['slug' => 'cached'], publish: true);
        $this->getJson('/api/v1/projects/cached')->assertOk();

        app(PublicationWorkflow::class)->unpublish($project, admin());
        $this->getJson('/api/v1/projects/cached')->assertNotFound();
        $this->getJson('/api/v1/projects')->assertJsonCount(0, 'data');
    });

    it('hides a published case study whose project is no longer visible', function () {
        $project = portfolioProject(['slug' => 'with-cs'], publish: true);
        $cs = CaseStudy::query()->create(['project_id' => $project->id, 'title' => 'CS', 'slug' => 'the-cs', 'summary' => 's',
            'overview' => '<p>o</p>', 'challenge' => '<p>c</p>', 'solution' => '<p>s</p>']);
        publishRecord($cs);
        $this->getJson('/api/v1/case-studies/the-cs')->assertOk();

        app(PublicationWorkflow::class)->unpublish($project, admin());
        $this->getJson('/api/v1/case-studies/the-cs')->assertNotFound();
    });
});

describe('field allowlisting', function () {
    it('never exposes the verification record, evidence, reviewers or storage paths', function () {
        $project = portfolioProject(['slug' => 'safe', 'client_name' => null], publish: true);
        $json = json_encode($this->getJson('/api/v1/projects/safe')->json());

        foreach (['SECRET-INTERNAL-NOTE', 'private-repo', 'Owned by Whizzonby', 'All engineering', 'approved_by', 'approved_fingerprint',
            'ownership', 'engineering_contribution', 'internal_notes', 'evidence', 'permission_', 'website-media', 'images/'] as $needle) {
            expect($json)->not->toContain($needle);
        }
    });

    it('names a client only with disclosure permission', function () {
        portfolioProject(['slug' => 'named', 'client_name' => 'Example Client Ltd', 'permission_client_identity' => true], publish: true);
        $this->getJson('/api/v1/projects/named')->assertJsonPath('data.client', 'Example Client Ltd');
    });

    it('shows product links only when verified', function () {
        $product = Product::query()->create(['name' => 'Tool', 'slug' => 'tool', 'summary' => 's', 'description' => '<p>d</p>', 'audience' => 'a',
            'permission_publish' => true, 'website_url' => 'https://tool.example.test', 'website_verified' => false,
            'play_store_url' => 'https://play.google.com/store/apps/details?id=x', 'play_store_verified' => true]);
        publishRecord($product);

        $links = $this->getJson('/api/v1/products/tool')->assertOk()->json('data.links');
        expect(array_column($links, 'type'))->toBe(['play_store']);
    });

    it('rejects unsafe or off-store product links', function () {
        expect(fn () => Product::query()->create(['name' => 'X', 'slug' => 'x', 'app_store_url' => 'https://evil.example.test/app']))
            ->toThrow(ValidationException::class)
            ->and(fn () => Product::query()->create(['name' => 'Y', 'slug' => 'y', 'website_url' => 'javascript:alert(1)']))
            ->toThrow(ValidationException::class);
    });
});

describe('filtering, search and pagination', function () {
    beforeEach(function () {
        $a = portfolioProject(['slug' => 'alpha', 'title' => 'Alpha booking platform', 'is_featured' => true]);
        attachService($a, 'software-engineering', 'retail-commerce');
        $b = portfolioProject(['slug' => 'beta', 'title' => 'Beta mobile app', 'classification' => 'technology_prototype', 'implementation_status' => 'prototype']);
        attachService($b, 'mobile-app-development', 'transport-logistics');
        publishRecord($a->refresh());
        publishRecord($b->refresh());
    });

    it('filters by service, industry, classification, technology and status', function () {
        expect(array_column($this->getJson('/api/v1/projects?service=mobile-app-development')->json('data'), 'slug'))->toBe(['beta'])
            ->and(array_column($this->getJson('/api/v1/projects?industry=retail-commerce')->json('data'), 'slug'))->toBe(['alpha'])
            ->and(array_column($this->getJson('/api/v1/projects?classification=technology_prototype')->json('data'), 'slug'))->toBe(['beta'])
            ->and(array_column($this->getJson('/api/v1/projects?status=implemented')->json('data'), 'slug'))->toBe(['alpha'])
            ->and($this->getJson('/api/v1/projects?technology=laravel')->json('data'))->toHaveCount(2)
            ->and(array_column($this->getJson('/api/v1/projects?featured=1')->json('data'), 'slug'))->toBe(['alpha']);
    });

    it('searches titles and approved descriptions only', function () {
        expect(array_column($this->getJson('/api/v1/projects?q=booking')->json('data'), 'slug'))->toBe(['alpha'])
            ->and($this->getJson('/api/v1/projects?q=SECRET-INTERNAL-NOTE')->json('data'))->toBe([]);
    });

    it('paginates with metadata', function () {
        $page = $this->getJson('/api/v1/projects?per_page=1&page=2')->assertOk();
        expect($page->json('meta.pagination'))->toMatchArray(['total' => 2, 'page' => 2, 'per_page' => 1, 'last_page' => 2])
            ->and($page->json('data'))->toHaveCount(1);
    });

    it('validates filters', function (string $query) {
        $this->getJson('/api/v1/projects?'.$query)->assertStatus(422)->assertJsonPath('error.code', 'validation_failed');
    })->with(['classification=client_success', 'service=../etc', 'per_page=500', 'q='.str_repeat('a', 101)]);
});

describe('canonical routes', function () {
    it('points a project with a published case study at the case study', function () {
        $project = portfolioProject(['slug' => 'canon'], publish: true);
        $cs = CaseStudy::query()->create(['project_id' => $project->id, 'title' => 'Canon CS', 'slug' => 'canon-cs', 'summary' => 's',
            'overview' => '<p>o</p>', 'challenge' => '<p>c</p>', 'solution' => '<p>s</p>']);
        publishRecord($cs);

        $this->getJson('/api/v1/projects/canon')->assertJsonPath('data.href', '/case-studies/canon-cs');
        $sitemap = json_encode($this->getJson('/api/v1/site/sitemap')->json(), JSON_UNESCAPED_SLASHES);
        expect($sitemap)->toContain('/case-studies/canon-cs')->not->toContain('/our-work/canon');
    });
});

describe('industries', function () {
    it('lists the seven published industries with capability copy', function () {
        $this->getJson('/api/v1/industries')->assertOk()->assertJsonCount(7, 'data');
        $this->getJson('/api/v1/industries/financial-services')->assertOk()
            ->assertJsonPath('data.slug', 'financial-services')
            ->assertJsonPath('data.projects', []);
    });

    it('shows only published projects on an industry page and 404s unpublished industries', function () {
        $live = portfolioProject(['slug' => 'fin-live']);
        $live->industries()->sync(Industry::query()->where('slug', 'financial-services')->pluck('id'));
        publishRecord($live->refresh());
        $draft = portfolioProject(['slug' => 'fin-draft']);
        $draft->industries()->sync(Industry::query()->where('slug', 'financial-services')->pluck('id'));

        expect(array_column($this->getJson('/api/v1/industries/financial-services')->json('data.projects'), 'slug'))->toBe(['fin-live']);

        Industry::query()->where('slug', 'education')->first()->update(['status' => Industry::STATUS_DRAFT]);
        $this->getJson('/api/v1/industries/education')->assertNotFound();
    });
});

describe('project media access', function () {
    function screenshot(Project $p, bool $permitted): MediaAsset
    {
        $asset = app(MediaUploader::class)->store(UploadedFile::fake()->image('shot.png', 40, 20), ['alt_text' => 'Screenshot of the dashboard']);
        $p->media()->create(['media_asset_id' => $asset->id, 'kind' => MediaKind::DesktopScreenshot, 'publish_permitted' => $permitted]);

        return $asset;
    }

    it('serves only permitted images of published projects', function () {
        $project = portfolioProject(['slug' => 'media', 'permission_screenshots' => true]);
        $permitted = screenshot($project, true);
        $notPermitted = screenshot($project, false);

        // Draft project: nothing is served.
        $this->get($permitted->publicUrl())->assertNotFound();

        publishRecord($project->refresh());
        $this->get($permitted->publicUrl())->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->get($notPermitted->publicUrl())->assertNotFound();
        expect(json_encode($this->getJson('/api/v1/projects/media')->json()))->toContain($permitted->uuid)->not->toContain($notPermitted->uuid);
    });
});

describe('secure draft previews', function () {
    it('previews a draft only with a valid token through the internal API', function () {
        $editor = admin(Role::ContentManager);
        $project = portfolioProject(['slug' => 'preview-me']);
        $token = PreviewToken::issue($editor, $project);

        $this->getJson("/api/v1/preview/$token")->assertNotFound();
        $this->getJson("/api/v1/preview/$token", ['X-Internal-Token' => 'wrong'])->assertNotFound();
        $res = $this->getJson("/api/v1/preview/$token", ['X-Internal-Token' => 'test-internal-token'])->assertOk()
            ->assertJsonPath('data.type', 'project')->assertJsonPath('data.data.slug', 'preview-me')
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        expect($res->headers->get('Cache-Control'))->toContain('no-store')
            ->and(json_encode($res->json()))->not->toContain('SECRET-INTERNAL-NOTE');

        // Still private everywhere else.
        $this->getJson('/api/v1/projects/preview-me')->assertNotFound();
    });

    it('rejects expired tokens, guessed tokens and tokens of deactivated administrators', function () {
        $editor = admin(Role::ContentManager);
        $project = portfolioProject();
        $headers = ['X-Internal-Token' => 'test-internal-token'];

        $expired = PreviewToken::issue($editor, $project);
        $this->travel(PreviewToken::TTL_MINUTES + 1)->minutes();
        $this->getJson("/api/v1/preview/$expired", $headers)->assertNotFound();
        $this->travelBack();

        $this->getJson('/api/v1/preview/'.str_repeat('a', 64), $headers)->assertNotFound();

        $token = PreviewToken::issue($editor, $project);
        $editor->forceFill(['is_active' => false])->saveQuietly();
        $this->getJson("/api/v1/preview/$token", $headers)->assertNotFound();
    });

    it('serves preview images only for the previewed record', function () {
        $editor = admin(Role::ContentManager);
        $mine = portfolioProject();
        $other = portfolioProject();
        $myAsset = app(MediaUploader::class)->store(UploadedFile::fake()->image('a.png', 20, 20), ['is_fixture' => true]);
        $otherAsset = app(MediaUploader::class)->store(UploadedFile::fake()->image('b.png', 20, 20));
        $mine->media()->create(['media_asset_id' => $myAsset->id, 'kind' => MediaKind::DesktopScreenshot]);
        $other->media()->create(['media_asset_id' => $otherAsset->id, 'kind' => MediaKind::DesktopScreenshot]);
        $token = PreviewToken::issue($editor, $mine);

        $this->get("/media/preview/$token/{$myAsset->uuid}.png")->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        $this->get("/media/preview/$token/{$otherAsset->uuid}.png")->assertNotFound();
        // Fixtures never become public.
        $this->get($myAsset->publicUrl())->assertNotFound();
    });
});

describe('enquiry context', function () {
    function enquiryPayload(array $extra = []): array
    {
        return $extra + [
            'full_name' => 'Ada Example', 'email' => 'ada@example.test', 'country' => 'GB', 'category' => 'general',
            'description' => 'We would like to discuss a similar platform for our organisation.', 'privacy_acknowledged' => true,
            'form_elapsed_ms' => 10000,
        ];
    }

    it('links validated, published context to the enquiry', function () {
        $project = portfolioProject(['slug' => 'ctx-project'], publish: true);
        $this->postJson('/api/v1/enquiries', enquiryPayload([
            'context_project' => 'ctx-project', 'context_industry' => 'education', 'context_service' => 'cloud-devops',
        ]))->assertCreated();

        $enquiry = Enquiry::query()->latest('id')->first();
        expect($enquiry->project_id)->toBe($project->id)
            ->and($enquiry->industry?->slug)->toBe('education')
            ->and($enquiry->service_slug)->toBe('cloud-devops')
            ->and($enquiry->contextLines())->toHaveKeys(['Related service', 'Related project', 'Related industry']);
    });

    it('drops unpublished or unknown references instead of storing them', function () {
        portfolioProject(['slug' => 'ctx-draft']);
        $this->postJson('/api/v1/enquiries', enquiryPayload([
            'context_project' => 'ctx-draft', 'context_product' => 'does-not-exist', 'context_case_study' => 'nope',
        ]))->assertCreated();

        $enquiry = Enquiry::query()->latest('id')->first();
        expect($enquiry->project_id)->toBeNull()->and($enquiry->product_id)->toBeNull()->and($enquiry->case_study_id)->toBeNull();
    });

    it('rejects malformed context values', function () {
        $this->postJson('/api/v1/enquiries', enquiryPayload(['context_project' => '<script>']))
            ->assertStatus(422);
    });
});

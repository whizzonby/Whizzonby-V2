<?php

use App\Modules\Audit\Models\AuditLog;
use App\Modules\Content\MediaUploader;
use App\Modules\Content\PublicContent;
use App\Modules\Identity\Role;
use App\Modules\Portfolio\MediaKind;
use App\Modules\Portfolio\Models\CaseStudy;
use App\Modules\Portfolio\Models\ContentApproval;
use App\Modules\Portfolio\Models\Product;
use App\Modules\Portfolio\Models\Project;
use App\Modules\Portfolio\Models\Technology;
use App\Modules\Portfolio\PublicationStatus;
use App\Modules\Portfolio\PublicationWorkflow;
use App\Modules\Portfolio\TechnologyCategory;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\MassAssignmentException;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

/*
| Sprint 3 §32: publication workflow, approval conditions, approval reset and bypass protection.
*/

function workflow(): PublicationWorkflow
{
    return app(PublicationWorkflow::class);
}

describe('creation and classification', function () {
    it('always creates projects as drafts, whatever the input', function () {
        $base = ['title' => 'Sneaky', 'slug' => 'sneaky', 'classification' => 'client_engagement', 'implementation_status' => 'prototype'];
        $workflowFields = ['publication_status' => 'published', 'approved_at' => now(), 'published_at' => now()];

        // Layer 1: workflow fields are not mass assignable.
        expect(fn () => Project::query()->create($base + $workflowFields))->toThrow(MassAssignmentException::class);

        // Layer 2: even when forced, a new record starts as a draft.
        $project = (new Project)->forceFill($base + $workflowFields);
        $project->save();
        expect($project->refresh()->publication_status)->toBe(PublicationStatus::Draft)
            ->and($project->approved_at)->toBeNull()
            ->and($project->published_at)->toBeNull()
            ->and($project->classification->label())->toBe('Client Engagement')
            ->and($project->implementation_status->label())->toBe('Prototype');
    });

    it('refuses publication changes outside the workflow, even for a Super Administrator', function () {
        $this->actingAs(admin());
        $project = portfolioProject();
        $project->publication_status = PublicationStatus::Published;
        expect(fn () => $project->save())->toThrow(AuthorizationException::class);
    });
});

describe('permissions for each workflow step', function () {
    it('lets Content Managers submit and publish but not approve', function () {
        $cm = admin(Role::ContentManager);
        $project = portfolioProject();

        workflow()->submit($project, $cm);
        expect($project->publication_status)->toBe(PublicationStatus::InReview)
            ->and(fn () => workflow()->approve($project, $cm))->toThrow(AuthorizationException::class);

        workflow()->approve($project, admin(Role::Administrator));
        workflow()->publish($project, $cm);
        expect($project->refresh()->publication_status)->toBe(PublicationStatus::Published);
    });

    it('refuses every transition for Viewers and Marketing Managers', function (Role $role) {
        $user = admin($role);
        $project = portfolioProject();
        expect(fn () => workflow()->submit($project, $user))->toThrow(AuthorizationException::class)
            ->and(fn () => workflow()->archive($project, $user))->toThrow(AuthorizationException::class);
    })->with([Role::Viewer, Role::MarketingManager]);

    it('records the reviewer, date and history, and audits status changes', function () {
        $approver = admin();
        $project = portfolioProject(publish: true, actor: $approver);

        expect($project->approved_by)->toBe($approver->id)
            ->and($project->approved_at)->not->toBeNull()
            ->and($project->approvalHistory()->pluck('action')->all())
            ->toBe([ContentApproval::PUBLISHED, ContentApproval::APPROVED, ContentApproval::SUBMITTED])
            ->and(AuditLog::query()->where('event', 'project.updated')->where('auditable_id', $project->id)->count())->toBeGreaterThanOrEqual(3);
    });

    it('requires a reason to return a record for revision and clears its approval', function () {
        $project = portfolioProject();
        workflow()->submit($project, admin());
        workflow()->approve($project, admin());

        expect(fn () => workflow()->returnForRevision($project, admin(), ''))->toThrow(ValidationException::class);
        workflow()->returnForRevision($project, admin(), 'Confirm the client permission.');
        expect($project->refresh()->publication_status)->toBe(PublicationStatus::Draft)->and($project->approved_at)->toBeNull();
    });

    it('rejects transitions from the wrong state', function () {
        $project = portfolioProject();
        expect(fn () => workflow()->publish($project, admin()))->toThrow(ValidationException::class);
    });

    it('archives records, makes them read-only and restores them as drafts', function () {
        $project = portfolioProject(publish: true);
        workflow()->archive($project, admin());
        expect($project->refresh()->publication_status)->toBe(PublicationStatus::Archived)
            ->and(admin(Role::ContentManager)->can('update', $project))->toBeFalse();

        workflow()->restore($project, admin());
        expect($project->refresh()->publication_status)->toBe(PublicationStatus::Draft)->and($project->approved_at)->toBeNull();
    });
});

describe('approval conditions', function () {
    function blockersFor(Project $project): array
    {
        return $project->refresh()->approvalBlockers();
    }

    it('cannot be approved without verified evidence', function () {
        $project = portfolioProject();
        $project->evidence()->update(['verified_at' => null]);
        workflow()->submit($project, admin());
        expect(fn () => workflow()->approve($project, admin()))->toThrow(ValidationException::class)
            ->and(blockersFor($project))->toContain('Add and verify at least one piece of supporting evidence.');
    });

    it('requires publication permission and a technology', function () {
        $project = portfolioProject(['permission_publish' => false]);
        $project->technologies()->detach();
        expect(blockersFor($project))
            ->toContain('Permission to publish has not been confirmed.')
            ->toContain('Select at least one technology that was actually used.');
    });

    it('refuses to name a client without disclosure permission', function () {
        $project = portfolioProject(['client_name' => 'Example Client Ltd']);
        expect(blockersFor($project))->toContain('A client is named but permission to disclose the client has not been confirmed. Remove the name or record the permission.');
    });

    it('requires third-party attribution for technology adaptations', function () {
        $project = portfolioProject(['classification' => 'technology_adaptation']);
        expect(implode(' ', blockersFor($project)))->toContain('Technology adaptations must record the third-party components');
    });

    it('never lets fixture images be permitted for publication', function () {
        $project = portfolioProject(['permission_screenshots' => true]);
        $fixture = app(MediaUploader::class)->store(UploadedFile::fake()->image('f.png', 20, 20), ['is_fixture' => true, 'alt_text' => 'x']);

        expect(fn () => $project->media()->create(['media_asset_id' => $fixture->id, 'kind' => MediaKind::DesktopScreenshot, 'publish_permitted' => true]))
            ->toThrow(ValidationException::class);
        expect(fn () => $fixture->update(['visibility' => 'public']))->toThrow(ValidationException::class);
    });

    it('requires a case study project to be approved first, and published before the case study', function () {
        $project = portfolioProject();
        $cs = CaseStudy::query()->create(['project_id' => $project->id, 'title' => 'CS', 'slug' => 'cs', 'summary' => 's',
            'overview' => '<p>o</p>', 'challenge' => '<p>c</p>', 'solution' => '<p>s</p>']);
        workflow()->submit($cs, admin());
        expect(fn () => workflow()->approve($cs, admin()))->toThrow(ValidationException::class);

        workflow()->submit($project, admin());
        workflow()->approve($project, admin());
        workflow()->approve($cs, admin());
        expect(fn () => workflow()->publish($cs, admin()))->toThrow(ValidationException::class);

        workflow()->publish($project, admin());
        workflow()->publish($cs, admin());
        expect($cs->refresh()->publication_status)->toBe(PublicationStatus::Published);
    });
});

describe('material changes reset approval', function () {
    it('unpublishes a project when a claim field changes', function () {
        $project = portfolioProject(publish: true);
        $this->actingAs(admin(Role::ContentManager));
        $project->update(['summary' => 'Now claims something new']);

        expect($project->refresh()->publication_status)->toBe(PublicationStatus::Draft)
            ->and($project->approved_at)->toBeNull()
            ->and($project->approval_reset_at)->not->toBeNull()
            ->and($project->approvalHistory()->first()->action)->toBe(ContentApproval::APPROVAL_RESET);
        $this->getJson('/api/v1/projects/'.$project->slug)->assertNotFound();
    });

    it('does not reset approval for internal, non-claim fields', function () {
        $project = portfolioProject(publish: true);
        $project->update(['internal_notes' => 'A new internal note', 'display_order' => 99]);
        expect($project->refresh()->publication_status)->toBe(PublicationStatus::Published);
    });

    it('resets approval when technologies change (relationship changes)', function () {
        $project = portfolioProject(publish: true);
        $other = Technology::query()->create(['name' => 'Rust', 'slug' => 'rust', 'category' => TechnologyCategory::Language]);
        $project->technologies()->attach($other->id);
        expect($project->refresh()->reconcileApproval())->toBeTrue()
            ->and($project->publication_status)->toBe(PublicationStatus::Draft);
    });

    it('resets approval when publishable media change', function () {
        $project = portfolioProject(['permission_screenshots' => true], publish: true);
        $asset = app(MediaUploader::class)->store(UploadedFile::fake()->image('s.png', 40, 20), ['alt_text' => 'Screenshot']);
        $project->media()->create(['media_asset_id' => $asset->id, 'kind' => MediaKind::DesktopScreenshot, 'publish_permitted' => true]);
        expect($project->refresh()->publication_status)->toBe(PublicationStatus::Draft);
    });

    it('hides claims edited directly in the database (bypass) even though the status still says published', function () {
        $project = portfolioProject(publish: true);
        $this->getJson('/api/v1/projects/'.$project->slug)->assertOk();

        DB::table('projects')->where('id', $project->id)->update(['summary' => 'Unapproved claim injected via SQL']);
        PublicContent::bump();

        $this->getJson('/api/v1/projects/'.$project->slug)->assertNotFound();
        $this->getJson('/api/v1/projects')->assertJsonCount(0, 'data');
        expect(json_encode($this->getJson('/api/v1/site/sitemap')->json()))->not->toContain($project->slug);
    });

    it('also resets products and case studies on material changes', function () {
        $project = portfolioProject(publish: true);
        $product = Product::query()->create(['project_id' => $project->id, 'name' => 'P', 'slug' => 'p', 'summary' => 's',
            'description' => '<p>d</p>', 'audience' => 'a', 'permission_publish' => true]);
        publishRecord($product);
        $product->update(['website_url' => 'https://example.test', 'website_verified' => true]);
        expect($product->refresh()->publication_status)->toBe(PublicationStatus::Draft);
    });
});

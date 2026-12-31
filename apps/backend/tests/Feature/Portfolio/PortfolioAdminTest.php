<?php

use App\Filament\Resources\Industries\Pages\EditIndustry;
use App\Filament\Resources\Projects\Pages\CreateProject;
use App\Filament\Resources\Projects\Pages\EditProject;
use App\Filament\Resources\Projects\Pages\ListProjects;
use App\Filament\Resources\Projects\RelationManagers\EvidenceRelationManager;
use App\Modules\Audit\Models\AuditLog;
use App\Modules\Content\Jobs\RevalidateFrontend;
use App\Modules\Content\MediaUploader;
use App\Modules\Content\SvgSanitizer;
use App\Modules\Identity\Role;
use App\Modules\Portfolio\Models\Industry;
use App\Modules\Portfolio\Models\PreviewToken;
use App\Modules\Portfolio\Models\Project;
use App\Modules\Portfolio\Models\ProjectEvidence;
use App\Modules\Portfolio\Models\Technology;
use App\Modules\Portfolio\PublicationStatus;
use App\Modules\Portfolio\PublicationWorkflow;
use Database\Seeders\ContentSeeder;
use Filament\Facades\Filament;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

/*
| Sprint 3 §27–31, §44: administration, evidence access, diagrams and seeded candidates.
*/

beforeEach(fn () => Filament::setCurrentPanel('admin'));

describe('project administration', function () {
    it('lets a Content Manager create a project, which always starts as a draft', function () {
        $this->actingAs(adminWithMfa(Role::ContentManager));
        Livewire::test(CreateProject::class)
            ->fillForm(['title' => 'New project', 'slug' => 'new-project', 'classification' => 'engineering_project', 'implementation_status' => 'prototype'])
            ->call('create')->assertHasNoFormErrors();

        expect(Project::query()->where('slug', 'new-project')->first()->publication_status)->toBe(PublicationStatus::Draft);
    });

    it('shows workflow actions according to permission', function () {
        $project = portfolioProject();
        $this->actingAs(adminWithMfa(Role::ContentManager));
        Livewire::test(EditProject::class, ['record' => $project->getRouteKey()])
            ->assertActionVisible('submit')->assertActionHidden('approve')->assertActionVisible('preview');

        $project->refresh();
        app(PublicationWorkflow::class)->submit($project, admin());
        $this->actingAs(adminWithMfa(Role::Administrator));
        Livewire::test(EditProject::class, ['record' => $project->getRouteKey()])
            ->assertActionVisible('approve')
            ->callAction('approve', data: ['note' => 'Checked against the repository'])
            ->assertNotified('Claims approved');
        expect($project->refresh()->publication_status)->toBe(PublicationStatus::Approved);
    });

    it('explains why a project cannot be approved yet', function () {
        $project = portfolioProject(['permission_publish' => false]);
        app(PublicationWorkflow::class)->submit($project, admin());
        $this->actingAs(adminWithMfa());
        Livewire::test(EditProject::class, ['record' => $project->getRouteKey()])
            ->callAction('approve')->assertNotified('Not possible yet');
        expect($project->refresh()->publication_status)->toBe(PublicationStatus::InReview);
    });

    it('resets approval when claims are edited in the form', function () {
        $project = portfolioProject(publish: true);
        $this->actingAs(adminWithMfa(Role::ContentManager));
        Livewire::test(EditProject::class, ['record' => $project->getRouteKey()])
            ->fillForm(['summary' => 'A changed public claim'])->call('save')->assertHasNoFormErrors();
        expect($project->refresh()->publication_status)->toBe(PublicationStatus::Draft);
    });

    it('opens a preview with an expiring token', function () {
        $project = portfolioProject();
        $this->actingAs(adminWithMfa(Role::ContentManager));
        Livewire::test(EditProject::class, ['record' => $project->getRouteKey()])->callAction('preview')->assertNotified('Preview opened');
        expect(PreviewToken::query()->where('previewable_id', $project->id)->first()->expires_at->isFuture())->toBeTrue();
    });

    it('lists seeded candidates as private drafts with no permissions', function () {
        $this->seed(ContentSeeder::class);
        expect(Project::query()->count())->toBe(7)
            ->and(Project::query()->where('publication_status', '!=', 'draft')->count())->toBe(0)
            ->and(Project::query()->where('permission_publish', true)->count())->toBe(0)
            ->and(ProjectEvidence::query()->whereNotNull('verified_at')->count())->toBe(0)
            ->and(Project::query()->where('slug', 'whizzonby-mobility')->first()->classification->value)->toBe('technology_adaptation');

        $this->actingAs(adminWithMfa(Role::Viewer));
        Livewire::test(ListProjects::class)->assertCanSeeTableRecords(Project::all())->assertActionHidden('create');
    });
});

describe('private evidence', function () {
    it('hides evidence from roles without the evidence permission', function (Role $role, bool $visible) {
        $project = portfolioProject();
        $this->actingAs(adminWithMfa($role));
        expect(EvidenceRelationManager::canViewForRecord($project, EditProject::class))->toBe($visible);
    })->with([
        'Super Administrator' => [Role::SuperAdministrator, true],
        'Administrator' => [Role::Administrator, true],
        'Business Development Manager' => [Role::BusinessDevelopmentManager, true],
        'Content Manager' => [Role::ContentManager, false],
        'Viewer' => [Role::Viewer, false],
    ]);

    it('keeps evidence references out of the audit log', function () {
        $project = portfolioProject();
        $log = AuditLog::query()->where('event', 'project_evidence.created')->latest('id')->first();
        expect(json_encode($log->new_values))->not->toContain('private-repo');
    });
});

describe('industries and technologies', function () {
    it('prevents roles without industries.manage from publishing industry pages', function () {
        $this->seed(ContentSeeder::class);
        $industry = Industry::query()->where('slug', 'education')->first();
        $this->actingAs(admin(Role::Viewer));
        $industry->status = Industry::STATUS_DRAFT;
        expect(fn () => $industry->save())->toThrow(AuthorizationException::class);
    });

    it('sanitises industry rich text', function () {
        $this->seed(ContentSeeder::class);
        $this->actingAs(adminWithMfa(Role::ContentManager));
        $industry = Industry::query()->where('slug', 'education')->first();
        Livewire::test(EditIndustry::class, ['record' => $industry->getRouteKey()])
            ->fillForm(['introduction' => '<p>Safe</p><script>alert(1)</script><img src=x onerror=alert(1)>'])->call('save');
        expect($industry->refresh()->introduction)->toContain('Safe')->not->toContain('script')->not->toContain('onerror');
    });

    it('cannot delete a technology that a project uses', function () {
        $project = portfolioProject();
        $technology = Technology::query()->where('slug', 'laravel')->first();
        expect(admin(Role::ContentManager)->can('delete', $technology))->toBeFalse();
    });
});

describe('architecture diagrams (SVG)', function () {
    it('removes scripts, handlers, external references and embedded content', function () {
        $dirty = <<<'SVG'
            <svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" viewBox="0 0 100 50" onload="alert(1)">
              <script>alert(1)</script>
              <style>@import url(https://evil.example.test/x.css);</style>
              <foreignObject><div xmlns="http://www.w3.org/1999/xhtml">html</div></foreignObject>
              <image href="https://evil.example.test/track.png"/>
              <a href="javascript:alert(1)"><text x="1" y="10">link</text></a>
              <rect x="1" y="1" width="10" height="10" fill="url(#g)" style="fill:url(https://evil.example.test/a)"/>
              <use xlink:href="https://evil.example.test/sprite.svg#icon"/>
              <use href="#local"/>
              <text x="5" y="40" onclick="alert(1)">API gateway</text>
            </svg>
            SVG;
        $clean = app(SvgSanitizer::class)->sanitise($dirty);

        foreach (['script', 'onload', 'onclick', '@import', 'foreignObject', '<image', 'javascript:', 'evil.example.test', '<a '] as $bad) {
            expect($clean)->not->toContain($bad);
        }
        expect($clean)->toContain('API gateway')->toContain('<rect')->toContain('href="#local"')->toContain('fill="url(#g)"');
    });

    it('rejects DOCTYPEs, entities and non-SVG documents', function (string $svg) {
        expect(fn () => app(SvgSanitizer::class)->sanitise($svg))->toThrow(ValidationException::class);
    })->with([
        'xxe' => '<?xml version="1.0"?><!DOCTYPE svg [<!ENTITY x SYSTEM "file:///etc/passwd">]><svg xmlns="http://www.w3.org/2000/svg"><text>&x;</text></svg>',
        'html' => '<html><body>hi</body></html>',
        'broken' => '<svg',
    ]);

    it('stores sanitised SVG diagrams with dimensions from the viewBox', function () {
        $file = UploadedFile::fake()->createWithContent('diagram.svg', '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 960 420"><rect width="10" height="10"/></svg>');
        $asset = app(MediaUploader::class)->store($file);
        expect($asset->mime_type)->toBe('image/svg+xml')->and($asset->width)->toBe(960)->and($asset->height)->toBe(420);
    });
});

describe('cache invalidation', function () {
    it('asks the frontend to revalidate on content changes, and never blocks a save when it is down', function () {
        config(['whizzonby.frontend_revalidate.url' => 'http://frontend.test', 'whizzonby.frontend_revalidate.secret' => 's3cret']);
        Http::fake(['frontend.test/*' => Http::response('down', 503)]);

        Queue::fake();
        $project = portfolioProject(publish: true);
        expect($project->refresh()->publication_status)->toBe(PublicationStatus::Published);
        // Sent once, at the end of the request (tests flush explicitly).
        Http::assertNothingSent();
        RevalidateFrontend::flush();
        Http::assertSent(fn ($request) => $request->url() === 'http://frontend.test/api/revalidate'
            && $request->header('X-Revalidate-Secret') === ['s3cret']
            && in_array('site-content', $request['tags'], true));
        Http::assertSentCount(1);
        // The frontend was down: a retry is queued, and the save still succeeded.
        Queue::assertPushed(RevalidateFrontend::class, fn (RevalidateFrontend $job) => in_array('site-content', $job->tags, true));
    });

    it('revalidates immediately on withdrawal, without needing a queue worker (Sprint 5 §3.2)', function () {
        config(['whizzonby.frontend_revalidate.url' => 'http://frontend.test', 'whizzonby.frontend_revalidate.secret' => 's3cret']);
        $project = portfolioProject(publish: true);
        RevalidateFrontend::flush();
        Queue::fake();
        Http::fake(['frontend.test/*' => Http::response(['revalidated' => ['site-content']])]);

        app(PublicationWorkflow::class)->unpublish($project->refresh(), admin(), 'Withdrawn');
        RevalidateFrontend::flush();

        Http::assertSent(fn ($request) => in_array('site-content', $request['tags'], true));
        Queue::assertNothingPushed();
        // The public API stops serving it straight away too.
        $this->getJson("/api/v1/projects/{$project->slug}")->assertNotFound();
    });
});

describe('admin media previews', function () {
    it('serves private thumbnails only to signed-in administrators with media or portfolio access', function () {
        $asset = app(MediaUploader::class)->store(UploadedFile::fake()->image('p.png', 10, 10));
        $url = route('filament.admin.media-preview', ['uuid' => $asset->uuid]);

        $this->get($url)->assertRedirect();
        $this->actingAs(adminWithMfa(Role::Viewer))->get($url)->assertOk()->assertHeader('Cache-Control', 'no-store, private');
    });
});

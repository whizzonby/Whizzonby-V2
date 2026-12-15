<?php

use App\Filament\Resources\Enquiries\Pages\ListEnquiries;
use App\Filament\Resources\Enquiries\Pages\ViewEnquiry;
use App\Filament\Resources\Enquiries\RelationManagers\NotesRelationManager;
use App\Filament\Resources\MediaAssets\Pages\CreateMediaAsset;
use App\Filament\Resources\Services\Pages\EditService;
use App\Filament\Resources\Services\Pages\ListServices;
use App\Modules\Audit\Models\AuditLog;
use App\Modules\Content\MediaUploader;
use App\Modules\Content\Models\MediaAsset;
use App\Modules\Content\Models\Service;
use App\Modules\Enquiries\EnquiryStatus;
use App\Modules\Enquiries\Models\Enquiry;
use App\Modules\Enquiries\Models\EnquiryNote;
use App\Modules\Identity\Role;
use Database\Seeders\ContentSeeder;
use Filament\Facades\Filament;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Spatie\Permission\PermissionRegistrar;

beforeEach(fn () => Filament::setCurrentPanel('admin'));

describe('enquiry authorisation', function () {
    it('restricts enquiry screens to roles that handle enquiries', function () {
        $e = Enquiry::factory()->create();
        $allowed = [Role::SuperAdministrator, Role::Administrator, Role::BusinessDevelopmentManager, Role::ProcurementManager];

        foreach (Role::cases() as $role) {
            $expected = in_array($role, $allowed, true) ? 200 : 403;
            $user = adminWithMfa($role);
            $this->actingAs($user)->get('/admin/enquiries')->assertStatus($expected);
            $this->actingAs($user)->get("/admin/enquiries/{$e->id}")->assertStatus($expected);
        }
    });

    it('never allows enquiries to be created or edited in the panel', function () {
        $admin = adminWithMfa();
        expect($admin->can('create', Enquiry::class))->toBeFalse();
        $this->actingAs($admin)->get('/admin/enquiries/create')->assertNotFound();
    });
});

describe('enquiry handling', function () {
    it('updates status and audits it', function () {
        $this->actingAs($user = adminWithMfa(Role::BusinessDevelopmentManager));
        $e = Enquiry::factory()->create();

        Livewire::test(ViewEnquiry::class, ['record' => $e->getRouteKey()])
            ->callAction('changeStatus', data: ['status' => EnquiryStatus::UnderReview->value])
            ->assertNotified('Status updated');

        expect($e->fresh()->status)->toBe(EnquiryStatus::UnderReview)
            ->and(AuditLog::where(['event' => 'enquiry.updated', 'auditable_id' => $e->id, 'user_id' => $user->id])->exists())->toBeTrue();
    });

    it('assigns only administrators who may see enquiries', function () {
        $this->actingAs(adminWithMfa(Role::BusinessDevelopmentManager));
        $colleague = admin(Role::ProcurementManager);
        $viewer = admin(Role::Viewer);
        $e = Enquiry::factory()->create();

        Livewire::test(ViewEnquiry::class, ['record' => $e->getRouteKey()])
            ->callAction('assign', data: ['assigned_to' => $colleague->id]);
        expect($e->fresh()->assigned_to)->toBe($colleague->id);

        // A Viewer is not offered as an option, and a tampered value is rejected by validation.
        Livewire::test(ViewEnquiry::class, ['record' => $e->getRouteKey()])
            ->callAction('assign', data: ['assigned_to' => $viewer->id])
            ->assertHasActionErrors(['assigned_to']);
        expect($e->fresh()->assigned_to)->toBe($colleague->id);
    });

    it('adds append-only internal notes', function () {
        $this->actingAs($user = adminWithMfa(Role::BusinessDevelopmentManager));
        $e = Enquiry::factory()->create();

        Livewire::test(NotesRelationManager::class, ['ownerRecord' => $e, 'pageClass' => ViewEnquiry::class])
            ->callTableAction('create', data: ['body' => 'Called back, <b>sending proposal</b>.']);

        $note = EnquiryNote::where('enquiry_id', $e->id)->firstOrFail();
        expect($note->body)->toBe('Called back, sending proposal.')->and($note->user_id)->toBe($user->id)
            ->and(fn () => $note->update(['body' => 'changed']))->toThrow(LogicException::class)
            ->and(AuditLog::where('event', 'enquiry_note.created')->first()->new_values['body'])->toBe('[redacted]');
    });

    it('lets read-only enquiry roles view but not change enquiries', function () {
        $e = Enquiry::factory()->create();
        $user = adminWithMfa(Role::BusinessDevelopmentManager);
        $user->roles()->first()->revokePermissionTo('enquiries.update');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->actingAs($user->fresh());

        Livewire::test(ViewEnquiry::class, ['record' => $e->getRouteKey()])->assertActionHidden('changeStatus')->assertActionHidden('assign');
    });

    it('filters the list by status tab and excludes spam from the open view', function () {
        $this->actingAs(adminWithMfa(Role::Administrator));
        $open = Enquiry::factory()->create();
        $spam = Enquiry::factory()->status(EnquiryStatus::Spam)->create();

        Livewire::test(ListEnquiries::class)->assertCanSeeTableRecords([$open])->assertCanNotSeeTableRecords([$spam]);
        Livewire::test(ListEnquiries::class, ['activeTab' => 'spam'])->assertCanSeeTableRecords([$spam]);
    });
});

describe('service management', function () {
    beforeEach(fn () => $this->seed(ContentSeeder::class));

    it('lets a content manager edit service content without code changes', function () {
        $this->actingAs(adminWithMfa(Role::ContentManager));
        $s = Service::where('slug', 'cybersecurity')->firstOrFail();

        Livewire::test(EditService::class, ['record' => $s->getRouteKey()])
            ->fillForm(['summary' => 'Updated summary for the security service page.'])
            ->call('save')->assertHasNoFormErrors();

        expect($s->fresh()->summary)->toBe('Updated summary for the security service page.')
            ->and($this->getJson('/api/v1/services/cybersecurity')->json('data.summary'))->toBe('Updated summary for the security service page.');
    });

    it('publishes and unpublishes from the list', function () {
        $this->actingAs(adminWithMfa(Role::ContentManager));
        $s = Service::where('slug', 'ai-data')->firstOrFail();

        Livewire::test(ListServices::class)->callTableAction('togglePublish', $s);
        expect($s->fresh()->status)->toBe(Service::STATUS_DRAFT);
        $this->getJson('/api/v1/services/ai-data')->assertNotFound();

        Livewire::test(ListServices::class)->callTableAction('togglePublish', $s);
        $this->getJson('/api/v1/services/ai-data')->assertOk();
    });

    it('prevents deleting approved services and blocks publishing without permission', function () {
        $admin = adminWithMfa();
        $s = Service::where('slug', 'cloud-devops')->firstOrFail();
        expect($admin->can('delete', $s))->toBeFalse();

        $this->actingAs(adminWithMfa(Role::Viewer));
        expect(fn () => $s->update(['status' => Service::STATUS_DRAFT]))->toThrow(AuthorizationException::class);
    });
});

describe('media library', function () {
    beforeEach(fn () => Storage::fake(MediaUploader::DISK));

    it('accepts a real image, re-encodes it and records dimensions', function () {
        $asset = app(MediaUploader::class)->store(UploadedFile::fake()->image('photo.jpg', 640, 480), ['alt_text' => 'A test image', 'visibility' => 'public']);

        expect($asset->width)->toBe(640)->and($asset->height)->toBe(480)->and($asset->mime_type)->toBe('image/jpeg')
            ->and($asset->path)->toMatch('#^images/\d{4}/\d{2}/[0-9a-f\-]{36}\.jpg$#')
            ->and($asset->original_filename)->toBe('photo.jpg');
        Storage::disk(MediaUploader::DISK)->assertExists($asset->path);

        $this->get($asset->publicUrl())->assertOk()->assertHeader('Content-Type', 'image/jpeg')->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Content-Security-Policy', "default-src 'none'; img-src 'self'; style-src 'unsafe-inline'; sandbox");
    });

    it('never serves private images', function () {
        $asset = app(MediaUploader::class)->store(UploadedFile::fake()->image('p.png', 10, 10), ['visibility' => 'private']);
        $this->get($asset->publicUrl())->assertNotFound();
    });

    // Sprint 3: SVG diagrams are accepted, but only after allowlist sanitisation (see SvgSanitizerTest).
    it('accepts SVG only after removing scripts', function () {
        $file = UploadedFile::fake()->createWithContent('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>');
        $asset = app(MediaUploader::class)->store($file);
        expect($asset->mime_type)->toBe('image/svg+xml')
            ->and(Storage::disk(MediaUploader::DISK)->get($asset->path))->not->toContain('script');
    });

    it('rejects disguised and non-image files', function (UploadedFile $file) {
        expect(fn () => app(MediaUploader::class)->store($file))->toThrow(ValidationException::class);
        expect(MediaAsset::count())->toBe(0);
    })->with([
        'php renamed as jpg' => fn () => UploadedFile::fake()->createWithContent('shell.jpg', '<?php echo "not an image"; ?>'),
        'html' => fn () => UploadedFile::fake()->createWithContent('page.png', '<html><script>alert(1)</script></html>'),
        'gif' => fn () => UploadedFile::fake()->image('anim.gif', 10, 10),
    ]);

    it('strips data appended after the image (polyglot files)', function () {
        $img = UploadedFile::fake()->image('a.jpg', 20, 20);
        file_put_contents($img->getRealPath(), file_get_contents($img->getRealPath()).'<?php echo "payload"; ?>');

        $asset = app(MediaUploader::class)->store($img);
        expect(Storage::disk(MediaUploader::DISK)->get($asset->path))->not->toContain('payload');
    });

    it('requires licence information and alt text for public images in the admin form', function () {
        $this->actingAs(adminWithMfa(Role::ContentManager));
        Livewire::test(CreateMediaAsset::class)
            ->fillForm(['file' => UploadedFile::fake()->image('x.jpg', 50, 50), 'visibility' => 'public'])
            ->call('create')
            ->assertHasFormErrors(['alt_text', 'source_url', 'licence']);
    });

    it('restricts media management to permitted roles', function () {
        $this->actingAs(adminWithMfa(Role::Viewer))->get('/admin/media/create')->assertForbidden();
        $this->actingAs(adminWithMfa(Role::ContentManager))->get('/admin/media/create')->assertOk();
    });
});

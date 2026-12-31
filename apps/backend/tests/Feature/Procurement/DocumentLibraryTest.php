<?php

use App\Modules\Identity\Role;
use App\Modules\Procurement\DocumentStorage;
use App\Modules\Procurement\DocumentWorkflow;
use App\Modules\Procurement\Enums\DocumentVisibility;
use App\Modules\Procurement\Enums\ScanStatus;
use App\Modules\Procurement\Enums\VersionStatus;
use App\Modules\Procurement\Models\DocumentApproval;
use App\Modules\Procurement\Models\DocumentDownload;
use App\Modules\Procurement\Models\DocumentVersion;
use App\Modules\Procurement\PublicProcurement;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/*
| Sprint 4 §11–§14: document library, versioning, approval, visibility, secure storage.
*/

beforeEach(function () {
    Storage::fake('procurement_documents');
    Storage::fake('procurement_evidence');
});

function docWorkflow(): DocumentWorkflow
{
    return app(DocumentWorkflow::class);
}

describe('creation, storage and file validation', function () {
    it('stores uploads privately under a UUID with a SHA-256 checksum, quarantined', function () {
        $doc = procurementDocument(['slug' => 'company-profile'], 'draft');
        $v = $doc->versions()->firstOrFail();

        expect($v->status)->toBe(VersionStatus::Draft)
            ->and($v->scan_status)->toBe(ScanStatus::Quarantined)
            ->and($v->path)->toBe("documents/{$v->uuid}.pdf")
            ->and($v->sha256)->toBe(hash('sha256', tinyPdf()))
            ->and($v->mime_type)->toBe('application/pdf')
            ->and($v->page_count)->toBe(1);
        Storage::disk('procurement_documents')->assertExists($v->path);
    });

    it('rejects files that are not PDFs, whatever their name', function () {
        $doc = procurementDocument([], 'draft');
        $fake = tempnam(sys_get_temp_dir(), 'x');
        file_put_contents($fake, "MZ\x90\x00 this is an executable pretending to be a pdf");
        expect(fn () => app(DocumentStorage::class)->storeUpload($doc, $fake, [], admin()))->toThrow(ValidationException::class);

        file_put_contents($fake, '<html><script>alert(1)</script></html>');
        expect(fn () => app(DocumentStorage::class)->storeUpload($doc, $fake, [], admin()))->toThrow(ValidationException::class);
    });

    it('rejects PDFs with active content, including hex-escaped names', function (string $payload) {
        $doc = procurementDocument([], 'draft');
        expect(fn () => app(DocumentStorage::class)->storeUpload($doc, tinyPdfFile($payload), [], admin()))
            ->toThrow(ValidationException::class);
    })->with([
        'javascript' => '/AA << /O << /S /JavaScript /JS (app.alert(1)) >> >>',
        'hex escaped' => '/OpenAction << /S /J#61vaScript >>',
        'launch' => '/OpenAction << /S /Launch /F (cmd.exe) >>',
        'embedded file' => '/Names << /EmbeddedFiles << >> >> /EmbeddedFile',
        'encrypted' => '/Encrypt 5 0 R',
    ]);

    it('flags auto-run actions for the reviewer without rejecting the file', function () {
        $doc = procurementDocument([], 'draft');
        $v = app(DocumentStorage::class)->storeUpload($doc, tinyPdfFile('/OpenAction [3 0 R /Fit]'), [], admin());
        expect($v->content_flags)->toBe(['/OpenAction']);
    });

    it('rejects oversized files', function () {
        $doc = procurementDocument([], 'draft');
        $big = tempnam(sys_get_temp_dir(), 'big');
        file_put_contents($big, tinyPdf().str_repeat(' ', DocumentStorage::MAX_BYTES));
        expect(fn () => app(DocumentStorage::class)->storeUpload($doc, $big, [], admin()))->toThrow(ValidationException::class);
    });
});

describe('versioning and immutability', function () {
    it('numbers versions and never overwrites an earlier file', function () {
        $doc = procurementDocument();
        $first = $doc->versions()->firstOrFail();
        $second = app(DocumentStorage::class)->storeUpload($doc, tinyPdfFile('/Rotate 0'), ['version_label' => '2.0', 'issue_date' => today()], admin());

        expect($second->version_number)->toBe(2)
            ->and($second->uuid)->not->toBe($first->uuid)
            ->and($second->sha256)->not->toBe($first->sha256);
        Storage::disk('procurement_documents')->assertExists($first->path);
    });

    it('refuses to change a version\'s file, or its details once submitted', function () {
        $v = procurementDocument([], 'approved')->versions()->firstOrFail();
        $v->sha256 = str_repeat('0', 64);
        expect(fn () => $v->save())->toThrow(LogicException::class);

        $v->refresh();
        $v->expiry_date = today()->addYear();
        expect(fn () => $v->save())->toThrow(LogicException::class);
    });

    it('refuses status changes outside the workflow', function () {
        $v = procurementDocument([], 'cleared')->versions()->firstOrFail();
        $v->status = VersionStatus::Published;
        expect(fn () => $v->save())->toThrow(LogicException::class);
    });

    it('keeps an append-only approval history with the checksum', function () {
        $v = procurementDocument()->versions()->firstOrFail();
        $actions = $v->approvals()->pluck('action')->reverse()->values()->all();
        expect($actions)->toBe(['security_cleared', 'submitted', 'approved', 'published'])
            ->and($v->approvals()->pluck('sha256')->unique()->all())->toBe([$v->sha256]);

        $entry = DocumentApproval::query()->firstOrFail();
        expect(fn () => $entry->update(['note' => 'changed']))->toThrow(LogicException::class)
            ->and(fn () => $entry->delete())->toThrow(LogicException::class);
    });

    it('supersedes the previous published version and revokes nothing silently', function () {
        $actor = admin();
        $doc = procurementDocument(actor: $actor);
        $old = $doc->versions()->firstOrFail();
        $new = app(DocumentStorage::class)->storeUpload($doc, tinyPdfFile('/Rotate 90'), ['version_label' => '2.0', 'issue_date' => today()], $actor);
        docWorkflow()->recordSecurityReview($new, $actor, true, 'Checked');
        docWorkflow()->submit($new, $actor);
        docWorkflow()->approve($new, $actor);
        docWorkflow()->publish($new, $actor);

        expect($old->refresh()->status)->toBe(VersionStatus::Superseded)
            ->and($old->retirement_reason)->toContain('2.0')
            ->and($doc->refresh()->publishedVersion->id)->toBe($new->id);
    });
});

describe('approval and publication', function () {
    it('refuses approval while the upload is quarantined', function () {
        $actor = admin();
        $v = procurementDocument([], 'draft', actor: $actor)->versions()->firstOrFail();
        docWorkflow()->submit($v, $actor);
        expect(fn () => docWorkflow()->approve($v, $actor))->toThrow(ValidationException::class);

        docWorkflow()->recordSecurityReview($v, $actor, true, 'Checked in a sandboxed viewer');
        docWorkflow()->approve($v, $actor);
        expect($v->refresh()->status)->toBe(VersionStatus::Approved);
    });

    it('returns a version rejected at security review', function () {
        $actor = admin();
        $v = procurementDocument([], 'draft', actor: $actor)->versions()->firstOrFail();
        docWorkflow()->submit($v, $actor);
        docWorkflow()->recordSecurityReview($v, $actor, false, 'Unexpected embedded links');
        expect($v->refresh()->status)->toBe(VersionStatus::Returned)->and($v->scan_status)->toBe(ScanStatus::Rejected)
            ->and(app(DocumentWorkflow::class)->approvalBlockers($v))->not->toBeEmpty();
    });

    it('keeps approval and publication as separate permissions', function () {
        $pm = admin(Role::ProcurementManager);
        $v = procurementDocument([], 'cleared')->versions()->firstOrFail();
        docWorkflow()->submit($v, $pm);
        expect(fn () => docWorkflow()->approve($v, $pm))->toThrow(AuthorizationException::class)
            ->and(fn () => docWorkflow()->recordSecurityReview($v, $pm, true, 'x'))->toThrow(AuthorizationException::class);
        expect(fn () => docWorkflow()->submit($v, admin(Role::ContentManager)))->toThrow(AuthorizationException::class);
    });

    it('requires the publish permission to change who can obtain a document', function () {
        $doc = procurementDocument(['visibility' => 'internal'], 'draft');
        $this->actingAs(admin(Role::BusinessDevelopmentManager));
        $doc->visibility = DocumentVisibility::Public;
        expect(fn () => $doc->save())->toThrow(AuthorizationException::class);
    });
});

describe('visibility enforcement', function () {
    it('lists public and on-request documents only, and never internal ones', function () {
        procurementDocument(['slug' => 'open-doc', 'visibility' => 'public']);
        procurementDocument(['slug' => 'restricted-doc', 'visibility' => 'on_request']);
        procurementDocument(['slug' => 'internal-doc', 'visibility' => 'internal']);
        procurementDocument(['slug' => 'draft-doc', 'visibility' => 'public'], 'approved');

        $res = $this->getJson('/api/v1/procurement/documents')->assertOk();
        expect(collect($res->json('data'))->pluck('access', 'slug')->all())->toBe(['open-doc' => 'download', 'restricted-doc' => 'request']);
        $this->getJson('/api/v1/procurement/documents/internal-doc')->assertNotFound();
        $this->getJson('/api/v1/procurement/documents/draft-doc')->assertNotFound();
    });

    it('serves files for public documents only, and records the download', function () {
        $public = procurementDocument(['slug' => 'open-doc', 'visibility' => 'public']);
        procurementDocument(['slug' => 'restricted-doc', 'visibility' => 'on_request']);
        procurementDocument(['slug' => 'internal-doc', 'visibility' => 'internal']);

        $res = $this->get('/api/v1/procurement/documents/open-doc/file')->assertOk();
        expect($res->headers->get('content-type'))->toBe('application/pdf')
            ->and($res->headers->get('content-disposition'))->toContain('open-doc-v1.0.pdf')
            ->and($res->headers->get('x-content-type-options'))->toBe('nosniff')
            ->and(DocumentDownload::query()->where('channel', 'public')->count())->toBe(1);
        $this->get('/api/v1/procurement/documents/restricted-doc/file')->assertNotFound();
        $this->get('/api/v1/procurement/documents/internal-doc/file')->assertNotFound();
        $this->get('/api/v1/procurement/documents/..%2F..%2F.env/file')->assertNotFound();
        expect($public->publishedVersion)->not->toBeNull();
    });

    it('never exposes storage paths, checksums, owners or notes', function () {
        $doc = procurementDocument(['slug' => 'open-doc']);
        $v = $doc->versions()->firstOrFail();
        $body = $this->getJson('/api/v1/procurement/documents')->assertOk()->getContent();

        expect($body)->not->toContain($v->uuid)->not->toContain($v->sha256)->not->toContain('documents/')
            ->not->toContain('security_review')->not->toContain('First issue');
    });

    it('excludes expired documents even before the nightly job runs', function () {
        $this->travelTo(now()->subDays(10));
        procurementDocument(['slug' => 'short-lived'], 'published', ['expiry_date' => now()->addDays(3)]);
        $this->travelBack();
        PublicProcurement::bump();

        $this->getJson('/api/v1/procurement/documents')->assertOk()->assertJsonCount(0, 'data');
        $this->get('/api/v1/procurement/documents/short-lived/file')->assertNotFound();

        $this->artisan('procurement:refresh')->assertSuccessful();
        expect(DocumentVersion::query()->firstOrFail()->status)->toBe(VersionStatus::Expired);
    });

    it('removes a withdrawn document immediately, including cached listings', function () {
        $actor = admin();
        $doc = procurementDocument(['slug' => 'open-doc'], actor: $actor);
        $this->getJson('/api/v1/procurement/documents')->assertJsonCount(1, 'data');

        docWorkflow()->withdrawDocument($doc, $actor, 'Superseded by a new policy');
        $this->getJson('/api/v1/procurement/documents')->assertJsonCount(0, 'data');
        $this->get('/api/v1/procurement/documents/open-doc/file')->assertNotFound();
        expect($doc->versions()->firstOrFail()->status)->toBe(VersionStatus::Withdrawn);
    });
});

describe('admin downloads', function () {
    it('requires the restricted permission for non-public files and records admin downloads', function () {
        $restricted = procurementDocument(['visibility' => 'on_request'])->versions()->firstOrFail();
        $url = route('filament.admin.procurement-files.version', ['uuid' => $restricted->uuid]);

        $this->actingAs(adminWithMfa(Role::BusinessDevelopmentManager))->get($url)->assertForbidden();
        $this->actingAs(adminWithMfa(Role::ProcurementManager))->get($url)->assertOk();
        expect(DocumentDownload::query()->where('channel', 'admin')->count())->toBe(1);
    });

    it('offers quarantined files only to security reviewers', function () {
        $v = procurementDocument([], 'draft')->versions()->firstOrFail();
        $url = route('filament.admin.procurement-files.version', ['uuid' => $v->uuid]);
        $this->actingAs(adminWithMfa(Role::ProcurementManager))->get($url)->assertForbidden();
        $this->actingAs(adminWithMfa(Role::Administrator))->get($url)->assertOk();
    });
});

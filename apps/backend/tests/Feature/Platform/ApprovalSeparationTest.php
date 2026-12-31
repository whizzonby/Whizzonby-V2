<?php

use App\Modules\Audit\Models\AuditLog;
use App\Modules\Content\Models\Service;
use App\Modules\Identity\Approvals\ApprovalDomain;
use App\Modules\Identity\Approvals\ApprovalPolicy;
use App\Modules\Procurement\CapabilityStatements;
use App\Modules\Procurement\DocumentStorage;
use App\Modules\Procurement\DocumentWorkflow;
use App\Modules\Procurement\Enums\VersionStatus;
use App\Modules\Procurement\Models\CapabilityStatement;
use App\Modules\Procurement\Models\CapabilityStatementTemplate;
use App\Modules\Procurement\Models\DocumentVersion;
use App\Modules\Procurement\Models\ProcurementDocument;
use App\Modules\Settings\Models\SiteSetting;
use Database\Seeders\ContentSeeder;
use Database\Seeders\ProcurementSeeder;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/*
| Sprint 5 §3.6: configurable four-eyes approval. Off by default (a one-person team can't
| separate duties), but self-approval is then recorded openly; on, authors can't approve.
*/

beforeEach(fn () => Storage::fake('procurement_documents'));

function setPolicy(ApprovalDomain $domain, bool $fourEyes, bool $separatePublisher = false): void
{
    $p = ApprovalPolicy::query()->where('domain', $domain->value)->first() ?? new ApprovalPolicy;
    $p->domain = $domain;
    $p->four_eyes = $fourEyes;
    $p->separate_publisher = $separatePublisher;
    $p->save();
}

/** A draft procurement document version uploaded (and submitted) by $author. */
function versionBy($author): DocumentVersion
{
    $doc = new ProcurementDocument;
    $doc->forceFill(['title' => 'Policy', 'slug' => 'policy-'.Str::lower(Str::random(6)), 'category' => 'policy', 'visibility' => 'public'])->save();

    return app(DocumentStorage::class)->storeUpload($doc, tinyPdfFile(), ['version_label' => '1.0', 'issue_date' => today()], $author);
}

describe('procurement documents', function () {
    it('allows self-approval while four-eyes is off, and records it in the history', function () {
        $author = admin();
        $v = versionBy($author);
        $wf = app(DocumentWorkflow::class);
        $wf->recordSecurityReview($v, $author, true, 'Checked in a sandboxed viewer.');
        $wf->submit($v, $author);
        $wf->approve($v, $author);

        expect($v->refresh()->status)->toBe(VersionStatus::Approved);
        $notes = $v->approvals()->pluck('note')->implode(' ');
        expect($notes)->toContain('Self-approved: four-eyes approval is off for Procurement documents.');
    });

    it('with four-eyes on, the uploader can neither release the upload from quarantine nor approve it', function () {
        setPolicy(ApprovalDomain::ProcurementDocuments, true);
        $author = admin();
        $reviewer = admin();
        $v = versionBy($author);
        $wf = app(DocumentWorkflow::class);

        expect(fn () => $wf->recordSecurityReview($v, $author, true, 'Self review'))->toThrow(ValidationException::class);
        $wf->recordSecurityReview($v, $reviewer, true, 'Checked in a sandboxed viewer.');
        $wf->submit($v, $author);
        expect(fn () => $wf->approve($v->refresh(), $author))->toThrow(ValidationException::class);
        expect($v->refresh()->status)->toBe(VersionStatus::InReview);

        $wf->approve($v, $reviewer);
        expect($v->refresh()->status)->toBe(VersionStatus::Approved)
            ->and($v->approvals()->pluck('note')->implode(' '))->not->toContain('Self-approved');
    });

    it('a submitter who did not upload is also an author', function () {
        setPolicy(ApprovalDomain::ProcurementDocuments, true);
        [$uploader, $submitter, $approver] = [admin(), admin(), admin()];
        $v = versionBy($uploader);
        $wf = app(DocumentWorkflow::class);
        $wf->recordSecurityReview($v, $approver, true, 'ok');
        $wf->submit($v, $submitter);
        expect(fn () => $wf->approve($v->refresh(), $submitter))->toThrow(ValidationException::class);
    });

    it('with separate publication on, the approver cannot publish', function () {
        setPolicy(ApprovalDomain::ProcurementDocuments, true, true);
        [$author, $approver, $publisher] = [admin(), admin(), admin()];
        $v = versionBy($author);
        $wf = app(DocumentWorkflow::class);
        $wf->recordSecurityReview($v, $approver, true, 'ok');
        $wf->submit($v, $author);
        $wf->approve($v->refresh(), $approver);
        expect(fn () => $wf->publish($v->refresh(), $approver))->toThrow(ValidationException::class);
        $wf->publish($v->refresh(), $publisher);
        expect($v->refresh()->status)->toBe(VersionStatus::Published);
    });
});

describe('capability statements', function () {
    beforeEach(function () {
        $this->seed([ContentSeeder::class, ProcurementSeeder::class]);
        $this->actingAs(admin());
        foreach ([['legal', 'legal_name', '[TEST] Example Ltd'], ['company', 'description', '[TEST] A technology company.'],
            ['contact', 'procurement_email', 'bids@example.test']] as [$g, $k, $val]) {
            $s = SiteSetting::query()->firstOrNew(['group' => $g, 'key' => $k]);
            $s->value = $val;
            $s->save();
            $s->forceFill(['is_verified' => true, 'is_public' => true])->save();
        }
    });

    function draftStatementBy($editor): CapabilityStatement
    {
        test()->actingAs($editor);
        $t = CapabilityStatementTemplate::query()->where('key', 'corporate')->firstOrFail();
        $s = CapabilityStatement::query()->create([
            'capability_statement_template_id' => $t->id, 'title' => $t->name, 'slug' => 'four-eyes-'.Str::lower(Str::random(5)),
            'positioning' => $t->focus, 'contact_setting' => 'procurement_email', 'library_visibility' => 'public',
        ]);
        $s->services()->sync(Service::query()->whereIn('slug', $t->default_service_slugs)->pluck('id'));

        return $s->refresh();
    }

    it('with four-eyes on, the editor and the submitter cannot approve, and a workflow save does not make someone an author', function () {
        setPolicy(ApprovalDomain::CapabilityStatements, true);
        [$editor, $submitter, $approver] = [admin(), admin(), admin()];
        $s = draftStatementBy($editor);
        expect($s->updated_by)->toBe($editor->id);

        test()->actingAs($submitter);
        app(CapabilityStatements::class)->submit($s, $submitter);
        // Submitting is workflow bookkeeping: the editor stays the content author.
        expect($s->refresh()->updated_by)->toBe($editor->id)->and($s->submitted_by)->toBe($submitter->id);

        foreach ([$editor, $submitter] as $author) {
            expect(fn () => app(CapabilityStatements::class)->approve($s->refresh(), $author))->toThrow(ValidationException::class);
        }
        test()->actingAs($approver);
        app(CapabilityStatements::class)->approve($s->refresh(), $approver);
        expect($s->refresh()->status->value)->toBe('approved');
    });

    it('records self-approval in the audit log while four-eyes is off', function () {
        $owner = admin();
        $s = draftStatementBy($owner);
        app(CapabilityStatements::class)->submit($s, $owner);
        app(CapabilityStatements::class)->approve($s->refresh(), $owner);
        expect(AuditLog::query()->where('event', 'capability_statement.approved')->latest('id')->value('description'))
            ->toContain('Self-approved');
    });
});

it('audits policy changes', function () {
    $this->actingAs(admin());
    setPolicy(ApprovalDomain::Proposals, true);
    expect(AuditLog::query()->where('auditable_type', (new ApprovalPolicy)->getMorphClass())->exists())->toBeTrue();
});

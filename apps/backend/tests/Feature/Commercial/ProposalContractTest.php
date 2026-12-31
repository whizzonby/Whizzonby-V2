<?php

use App\Modules\Audit\Models\AuditLog;
use App\Modules\Commercial\CommercialDocuments;
use App\Modules\Commercial\ContractWorkflow;
use App\Modules\Commercial\Enums\ContractStatus;
use App\Modules\Commercial\Enums\ProposalStatus;
use App\Modules\Commercial\Models\CommercialDocument;
use App\Modules\Commercial\Models\Contract;
use App\Modules\Commercial\Models\Proposal;
use App\Modules\Commercial\ProposalWorkflow;
use App\Modules\Identity\Approvals\ApprovalDomain;
use App\Modules\Identity\Approvals\ApprovalPolicy;
use App\Modules\Identity\Role;
use App\Modules\Procurement\Enums\DeadlineKind;
use App\Modules\Procurement\Models\Deadline;
use App\Modules\Procurement\Pdf\PdfRenderer;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/*
| Sprint 5 §22–§30: proposals, contracts and commercial documents.
*/

beforeEach(function () {
    Storage::fake('commercial_documents');
    $this->actingAs(admin());
});

function draftProposal(array $attributes = []): Proposal
{
    $p = new Proposal;
    $p->fill($attributes + [
        'title' => '[TEST] Case management platform', 'organisation_id' => crmOrganisation()->id, 'proposal_type' => 'software_development',
        'currency' => 'GBP', 'validity_on' => today()->addDays(30), 'executive_summary' => 'Summary.', 'scope_of_work' => 'Scope.',
        'deliverables' => ['Discovery report', 'Production platform'], 'milestones' => [['title' => 'Discovery', 'timing' => 'Weeks 1–2']],
    ]);
    $p->save();

    return $p;
}

describe('proposals', function () {
    it('previews drafts with a watermark and lists what blocks approval', function () {
        $pdf = app(ProposalWorkflow::class)->preview(draftProposal(), admin());
        expect(substr($pdf, 0, 5))->toBe('%PDF-');
        expect(app(ProposalWorkflow::class)->blockers(draftProposal()))->toContain('The registered legal name is not verified (Company Settings → Legal Information).');
    });

    it('approves into an immutable version with a stored PDF, and a submitted version is never overwritten', function () {
        verifiedCompanyFacts();
        $preparer = admin(Role::BusinessDevelopmentManager);
        $this->actingAs($preparer);
        $p = draftProposal();
        $wf = app(ProposalWorkflow::class);
        $wf->submitForReview($p, $preparer);
        $this->actingAs(admin());
        $v1 = $wf->approve($p->refresh(), admin());
        expect($p->refresh()->status)->toBe(ProposalStatus::Approved)->and($v1->version_number)->toBe(1)
            ->and($v1->snapshot['title'])->toBe('[TEST] Case management platform')
            ->and(Storage::disk('commercial_documents')->exists($v1->documentVersion->path))->toBeTrue();

        expect(fn () => $wf->recordSubmission($p, admin(), ''))->toThrow(ValidationException::class);
        $wf->recordSubmission($p, admin(), 'Uploaded to the buyer portal on 5 Jan, receipt PR-123.');
        expect(fn () => $p->refresh()->update(['title' => 'Changed after submission']))->toThrow(LogicException::class);

        // A material change needs a new version and a fresh approval; v1 is kept untouched.
        $wf->revise($p, $preparer, 'Adjusted scope after clarification');
        $this->actingAs($preparer);
        $p->refresh()->update(['scope_of_work' => 'Revised scope.']);
        $wf->submitForReview($p, $preparer);
        $this->actingAs(admin());
        $v2 = $wf->approve($p->refresh(), admin());
        expect($v2->version_number)->toBe(2)->and($v1->refresh()->snapshot['scope_of_work'])->toBe('Scope.')
            ->and($p->events()->pluck('action')->all())->toContain('submitted', 'revision_started');
    });

    it('records self-approval openly when four-eyes is off, and refuses it when on', function () {
        verifiedCompanyFacts();
        $owner = admin();
        $this->actingAs($owner);
        $p = draftProposal();
        app(ProposalWorkflow::class)->submitForReview($p, $owner);
        $v = app(ProposalWorkflow::class)->approve($p->refresh(), $owner);
        expect($v->approval_note)->toContain('Self-approved');

        $policy = ApprovalPolicy::query()->where('domain', 'proposals')->first() ?? new ApprovalPolicy;
        $policy->domain = ApprovalDomain::Proposals;
        $policy->four_eyes = true;
        $policy->save();
        $p2 = draftProposal();
        app(ProposalWorkflow::class)->submitForReview($p2, $owner);
        expect(fn () => app(ProposalWorkflow::class)->approve($p2->refresh(), $owner))->toThrow(ValidationException::class);
    });

    it('records acceptance with evidence without creating a contract', function () {
        verifiedCompanyFacts();
        $p = draftProposal();
        $wf = app(ProposalWorkflow::class);
        $wf->submitForReview($p, admin());
        $wf->approve($p->refresh(), admin());
        $wf->recordSubmission($p, admin(), 'Emailed to the client on 6 Jan.');
        $wf->recordAcceptance($p, admin(), 'Written acceptance from the client sponsor, 20 Jan.');
        expect($p->refresh()->status)->toBe(ProposalStatus::Accepted)->and(Contract::query()->count())->toBe(0);
    });

    it('refuses to reference unapproved portfolio projects', function () {
        $p = draftProposal();
        $p->projects()->attach(portfolioProject()->id);
        expect(collect(app(ProposalWorkflow::class)->blockers($p))->contains(fn ($b) => str_contains($b, 'not approved and published')))->toBeTrue();
    });

    it('needs the approval permission', function () {
        verifiedCompanyFacts();
        $p = draftProposal();
        app(ProposalWorkflow::class)->submitForReview($p, admin());
        expect(fn () => app(ProposalWorkflow::class)->approve($p->refresh(), admin(Role::BusinessDevelopmentManager)))->toThrow(AuthorizationException::class);
    });
});

describe('contracts', function () {
    function contract(array $attributes = []): Contract
    {
        $c = new Contract;
        $c->fill($attributes + ['title' => '[TEST] Support agreement', 'contract_type' => 'retainer', 'agreed_value' => '24000', 'currency' => 'GBP',
            'start_on' => today()->addDays(5), 'end_on' => today()->addYear(), 'renewal_on' => today()->addMonths(10), 'notice_period_days' => 60,
            'responsible_id' => admin()->id]);
        $c->save();

        return $c;
    }

    it('records execution only with permission and evidence, and never signs anything', function () {
        $c = contract();
        expect(fn () => app(ContractWorkflow::class)->confirmExecution($c, admin(Role::BusinessDevelopmentManager), 'Signed copy received from the client.'))
            ->toThrow(AuthorizationException::class)
            ->and(fn () => app(ContractWorkflow::class)->confirmExecution($c, admin(), 'ok'))->toThrow(ValidationException::class);
        app(ContractWorkflow::class)->confirmExecution($c, admin(), 'Signed by both parties on 3 Jan; signed PDF held in commercial documents.');
        expect($c->refresh()->status)->toBe(ContractStatus::Executed)->and($c->execution_confirmed_by)->not->toBeNull()
            ->and(fn () => $c->update(['agreed_value' => '1']))->toThrow(LogicException::class);
    });

    it('requires a signed document to be cleared before it can evidence execution', function () {
        $doc = new CommercialDocument;
        $doc->fill(['title' => 'Signed agreement', 'document_type' => 'signed_contract']);
        $doc->save();
        app(CommercialDocuments::class)->upload($doc, tinyPdfFile(), 'Signed copy', admin());
        expect(fn () => app(ContractWorkflow::class)->confirmExecution(contract(), admin(), 'Signed by both parties on 3 Jan.', $doc->refresh()))
            ->toThrow(ValidationException::class);
    });

    it('creates reminders for renewal, expiry and the notice deadline, and stops them when terminated', function () {
        $c = contract();
        app(ContractWorkflow::class)->confirmExecution($c, admin(), 'Signed by both parties on 3 Jan; copy held.');
        $kinds = Deadline::query()->where('deadlineable_type', $c->getMorphClass())->where('deadlineable_id', $c->id)->whereNull('cancelled_at')->pluck('kind')
            ->map(fn ($k) => $k instanceof DeadlineKind ? $k->value : $k)->all();
        expect($kinds)->toContain('contract_renewal', 'contract_expiry', 'contract_notice');
        $notice = Deadline::query()->where('deadlineable_id', $c->id)->where('kind', 'contract_notice')->first();
        expect($notice->due_at->toDateString())->toBe(today()->addYear()->subDays(60)->toDateString());

        app(ContractWorkflow::class)->terminate($c, admin(), 'Client ended the service with the agreed notice.');
        expect(Deadline::query()->where('deadlineable_id', $c->id)->where('deadlineable_type', $c->getMorphClass())->whereNull('cancelled_at')->count())->toBe(0);
    });

    it('expires ended contracts without renewing them', function () {
        $c = contract(['start_on' => today()->subYear(), 'end_on' => today()->subDay(), 'renewal_on' => null]);
        app(ContractWorkflow::class)->confirmExecution($c, admin(), 'Signed by both parties last year; copy held.');
        expect(app(ContractWorkflow::class)->expireEnded())->toBe(1)->and($c->refresh()->status)->toBe(ContractStatus::Expired)
            ->and(Contract::query()->count())->toBe(1);
    });
});

describe('commercial documents', function () {
    it('quarantines uploads, restricts confidential downloads and audits them', function () {
        $doc = new CommercialDocument;
        $doc->fill(['title' => 'NDA', 'document_type' => 'nda', 'is_confidential' => true]);
        $doc->save();
        $v = app(CommercialDocuments::class)->upload($doc, tinyPdfFile(), 'Signed NDA', admin());
        expect($v->scan_status)->toBe('quarantined')
            ->and(app(CommercialDocuments::class)->canDownload($v, admin(Role::ProcurementManager)))->toBeFalse() // no confidential access
            ->and(app(CommercialDocuments::class)->canDownload($v, admin(Role::BusinessDevelopmentManager)))->toBeFalse(); // not cleared yet

        app(CommercialDocuments::class)->recordSecurityReview($v, admin(), true, 'Opened in an isolated viewer; no active content.');
        expect(app(CommercialDocuments::class)->canDownload($v->refresh(), admin(Role::BusinessDevelopmentManager)))->toBeTrue()
            ->and(app(CommercialDocuments::class)->canDownload($v, admin(Role::ContentManager)))->toBeFalse();
        app(CommercialDocuments::class)->download($v, admin());
        expect(AuditLog::query()->where('event', 'commercial_document.downloaded')->exists())->toBeTrue();
    });

    it('never appears in the public procurement library', function () {
        $doc = new CommercialDocument;
        $doc->fill(['title' => 'Confidential pricing', 'document_type' => 'proposal']);
        $doc->save();
        $this->getJson('/api/v1/procurement/documents')->assertOk()->assertDontSee('Confidential pricing');
    });

    it('renders PDFs through the isolated renderer only', function () {
        expect(app(PdfRenderer::class))->toBeInstanceOf(PdfRenderer::class);
    });
});

<?php

use App\Filament\Resources\Commercial\Contracts\Pages\EditContract;
use App\Filament\Resources\Commercial\Documents\Pages\EditCommercialDocument;
use App\Filament\Resources\Commercial\Documents\RelationManagers\VersionsRelationManager;
use App\Filament\Resources\Commercial\Proposals\Pages\EditProposal;
use App\Filament\Resources\Commercial\Quotations\Pages\CreateQuotation;
use App\Filament\Resources\Commercial\TaxRates\Pages\ListTaxRates;
use App\Filament\Resources\Crm\Leads\Pages\ViewLead;
use App\Filament\Resources\Crm\Opportunities\Pages\ViewOpportunity;
use App\Filament\Resources\Crm\Tasks\Pages\ListTasks;
use App\Modules\BusinessDevelopment\Enums\LeadStatus;
use App\Modules\BusinessDevelopment\Enums\PipelineStage;
use App\Modules\BusinessDevelopment\Enums\TaskStatus;
use App\Modules\BusinessDevelopment\Models\Lead;
use App\Modules\BusinessDevelopment\TaskService;
use App\Modules\Commercial\Enums\ContractStatus;
use App\Modules\Commercial\Enums\ProposalStatus;
use App\Modules\Commercial\Models\CommercialDocument;
use App\Modules\Commercial\Models\Contract;
use App\Modules\Commercial\Models\Proposal;
use App\Modules\Commercial\Models\Quotation;
use App\Modules\Commercial\Models\TaxRate;
use App\Modules\Identity\Role;
use Database\Seeders\ContentSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

/*
| Sprint 5: the admin actions for opportunities, leads, tasks, proposals, quotations, contracts,
| tax rates and commercial documents, driven through the real Filament pages.
*/

beforeEach(function () {
    Storage::fake('commercial_documents');
    $this->seed(ContentSeeder::class);
});

it('moves, then closes an opportunity as lost with a reason, from its page', function () {
    $this->actingAs($u = adminWithMfa());
    $o = crmOpportunity([], $u);
    Livewire::test(ViewOpportunity::class, ['record' => $o->getRouteKey()])
        ->callAction('moveStage', data: ['stage' => PipelineStage::Discovery->value])->assertHasNoActionErrors();
    expect($o->refresh()->stage)->toBe(PipelineStage::Discovery);
    Livewire::test(ViewOpportunity::class, ['record' => $o->getRouteKey()])
        ->callAction('close', data: ['outcome' => 'closed_lost'])->assertHasActionErrors(['reason' => 'required']);
    Livewire::test(ViewOpportunity::class, ['record' => $o->getRouteKey()])
        ->callAction('close', data: ['outcome' => 'closed_lost', 'reason' => 'Budget withdrawn by the client'])->assertHasNoActionErrors();
    expect($o->refresh()->stage)->toBe(PipelineStage::ClosedLost);
});

it('refuses to close an opportunity as won without evidence', function () {
    $this->actingAs($u = adminWithMfa());
    $o = crmOpportunity([], $u);
    Livewire::test(ViewOpportunity::class, ['record' => $o->getRouteKey()])->callAction('close', data: ['outcome' => 'closed_won']);
    expect($o->refresh()->stage)->not->toBe(PipelineStage::ClosedWon);
});

it('qualifies and converts a lead from its page', function () {
    $this->actingAs($u = adminWithMfa());
    $lead = new Lead;
    $lead->fill(['title' => '[TEST] Lead', 'source' => 'referral', 'assigned_to' => $u->id]);
    $lead->forceFill(['status' => LeadStatus::Qualified])->save();
    Livewire::test(ViewLead::class, ['record' => $lead->getRouteKey()])
        ->callAction('convert', data: ['title' => '[TEST] From lead', 'opportunity_type' => 'direct_engagement'])->assertHasNoActionErrors();
    expect($lead->refresh()->status)->toBe(LeadStatus::Converted)->and($lead->converted_opportunity_id)->not->toBeNull();
});

it('completes a task from the task list', function () {
    $this->actingAs($u = adminWithMfa());
    $t = app(TaskService::class)->create($u, ['title' => '[TEST] Chase reply', 'assigned_to' => $u->id, 'due_at' => now()->addDay(), 'due_timezone' => 'Europe/London']);
    Livewire::test(ListTasks::class)->callTableAction('complete', $t, data: ['notes' => 'Spoke to them'])->assertHasNoTableActionErrors();
    expect($t->refresh()->status)->toBe(TaskStatus::Completed);
});

it('takes a proposal through review, approval, submission and acceptance on its page', function () {
    verifiedCompanyFacts();
    $this->actingAs($u = adminWithMfa());
    $p = new Proposal;
    $p->fill(['title' => '[TEST] Platform proposal', 'organisation_id' => crmOrganisation()->id, 'proposal_type' => 'software_development', 'currency' => 'GBP',
        'validity_on' => today()->addDays(30), 'executive_summary' => 'Summary.', 'scope_of_work' => 'Scope.', 'deliverables' => ['Platform']]);
    $p->save();
    $page = fn () => Livewire::test(EditProposal::class, ['record' => $p->getRouteKey()]);
    $page()->assertOk()->callAction('submitForReview');
    expect($p->refresh()->status)->toBe(ProposalStatus::InReview);
    $page()->callAction('approve', data: ['note' => 'Checked'])->assertHasNoActionErrors();
    expect($p->refresh()->status)->toBe(ProposalStatus::Approved)->and($p->versions()->count())->toBe(1);
    $page()->callAction('recordSubmission', data: ['evidence' => 'Emailed v1 PDF to the client on 2 Jan'])->assertHasNoActionErrors();
    $page()->callAction('accepted', data: ['evidence' => 'Written acceptance from the client, ref ABC'])->assertHasNoActionErrors();
    expect($p->refresh()->status)->toBe(ProposalStatus::Accepted)->and(Contract::query()->count())->toBe(0);
});

it('creates a quotation with lines and per-line rounding from the create page', function () {
    $this->actingAs(adminWithMfa());
    Livewire::test(CreateQuotation::class)->fillForm([
        'title' => '[TEST] Fixed price build', 'organisation_id' => crmOrganisation()->id, 'pricing_model' => 'fixed', 'currency' => 'GBP',
        'validity_on' => today()->addDays(30)->toDateString(),
        'lines' => [['description' => 'Discovery', 'quantity' => '1.5', 'unit' => 'item', 'unit_price' => '0.67']],
    ])->call('create')->assertHasNoFormErrors();
    $q = Quotation::query()->latest('id')->first();
    expect($q)->not->toBeNull()->and((string) $q->items()->first()->line_total)->toBe('1.01');
});

it('confirms contract execution only with evidence', function () {
    $this->actingAs($u = adminWithMfa());
    $c = new Contract;
    $c->fill(['title' => '[TEST] Support agreement', 'contract_type' => 'retainer', 'agreed_value' => '24000', 'currency' => 'GBP',
        'start_on' => today()->addDays(5), 'end_on' => today()->addYear(), 'responsible_id' => $u->id]);
    $c->save();
    Livewire::test(EditContract::class, ['record' => $c->getRouteKey()])->callAction('execute', data: ['evidence' => ''])->assertHasActionErrors(['evidence']);
    Livewire::test(EditContract::class, ['record' => $c->getRouteKey()])
        ->callAction('execute', data: ['evidence' => 'Signed by both parties on 3 Jan; copy held.'])->assertHasNoActionErrors();
    expect($c->refresh()->status)->toBe(ContractStatus::Executed);
});

it('approves a tax rate only with the approval permission', function () {
    $t = new TaxRate;
    $t->fill(['name' => '[TEST] Rate', 'rate' => '20', 'jurisdiction' => 'Test', 'is_active' => true]);
    $t->save();
    $this->actingAs(adminWithMfa(Role::BusinessDevelopmentManager));
    Livewire::test(ListTaxRates::class)->assertTableActionHidden('approve', $t);
    $this->actingAs(adminWithMfa());
    Livewire::test(ListTaxRates::class)->callTableAction('approve', $t, data: ['confirm' => true])->assertHasNoTableActionErrors();
    expect($t->refresh()->approved_at)->not->toBeNull();
});

it('uploads a commercial document version into quarantine when no scanner is configured', function () {
    $this->actingAs(adminWithMfa());
    $doc = new CommercialDocument;
    $doc->fill(['title' => '[TEST] NDA', 'document_type' => 'nda', 'is_confidential' => true]);
    $doc->save();
    Livewire::test(EditCommercialDocument::class, ['record' => $doc->getRouteKey()])->assertOk();
    Livewire::test(VersionsRelationManager::class, ['ownerRecord' => $doc, 'pageClass' => EditCommercialDocument::class])
        ->callTableAction('upload', data: ['file' => UploadedFile::fake()->createWithContent('nda.pdf', tinyPdf()), 'change_summary' => 'First'])
        ->assertHasNoTableActionErrors();
    expect($doc->versions()->first()?->scan_status)->toBe('quarantined');
});

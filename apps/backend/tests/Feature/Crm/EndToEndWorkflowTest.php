<?php

use App\Filament\Widgets\Crm\CommercialValueWidget;
use App\Filament\Widgets\Crm\ExecutiveStatsWidget;
use App\Modules\BusinessDevelopment\EnquiryConversion;
use App\Modules\BusinessDevelopment\Enums\LeadStatus;
use App\Modules\BusinessDevelopment\Enums\PipelineStage;
use App\Modules\BusinessDevelopment\LeadWorkflow;
use App\Modules\BusinessDevelopment\Mail\CommunicationMail;
use App\Modules\BusinessDevelopment\Models\Activity;
use App\Modules\BusinessDevelopment\PipelineWorkflow;
use App\Modules\BusinessDevelopment\ProcurementLink;
use App\Modules\BusinessDevelopment\TaskService;
use App\Modules\Commercial\ContractWorkflow;
use App\Modules\Commercial\Enums\ContractStatus;
use App\Modules\Commercial\Enums\ProposalStatus;
use App\Modules\Commercial\Enums\QuotationStatus;
use App\Modules\Commercial\Models\Contract;
use App\Modules\Commercial\Models\Proposal;
use App\Modules\Commercial\Models\Quotation;
use App\Modules\Commercial\ProposalWorkflow;
use App\Modules\Commercial\QuotationWorkflow;
use App\Modules\Enquiries\EnquiryService;
use App\Modules\Enquiries\EnquiryStatus;
use App\Modules\Procurement\Enums\OpportunityStatus;
use App\Modules\Procurement\Models\Opportunity as Tender;
use App\Modules\Procurement\OpportunityWorkflow;
use Database\Seeders\ContentSeeder;
use Database\Seeders\CrmSeeder;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

/*
| Sprint 5 §44: the complete business workflow, step by step, using labelled test records.
| Nothing is sent, signed or submitted: submissions, acceptance and execution are recorded facts.
*/

beforeEach(function () {
    Mail::fake();
    Storage::fake('commercial_documents');
    $this->seed(ContentSeeder::class);
    $this->seed(CrmSeeder::class);
    verifiedCompanyFacts();
});

it('runs website enquiry → closed-won opportunity → updated dashboard', function () {
    $this->actingAs($u = adminWithMfa());

    // Website enquiry → enquiry review
    $e = app(EnquiryService::class)->submit(['full_name' => '[TEST] Jo Example', 'organisation' => '[TEST] Example Housing', 'email' => 'jo@housing.example.test',
        'country' => 'GB', 'category' => 'software-engineering', 'description' => 'We need a tenant repairs portal.'], 'test')['enquiry'];
    expect($e->status)->toBe(EnquiryStatus::New);

    // Organisation and contact creation (+ lead)
    $r = app(EnquiryConversion::class)->convert($e, $u, ['organisation_mode' => 'new', 'organisation_type' => 'ngo', 'contact_mode' => 'new', 'create' => 'lead', 'assigned_to' => $u->id]);
    expect($r['organisation']?->name)->toBe('[TEST] Example Housing')->and($r['contact']?->email)->toBe('jo@housing.example.test')
        ->and($e->refresh()->status)->toBe(EnquiryStatus::UnderReview);

    // Lead qualification → commercial opportunity
    foreach ([LeadStatus::Contacted, LeadStatus::Qualifying, LeadStatus::Qualified] as $s) {
        app(LeadWorkflow::class)->move($r['lead'], $u, $s, 'Budget and need confirmed');
    }
    $o = app(LeadWorkflow::class)->convert($r['lead']->refresh(), $u, ['title' => '[TEST] Repairs portal', 'opportunity_type' => 'software_development']);
    $o->forceFill([])->fill(['estimated_value' => '40000.00', 'currency' => 'GBP', 'probability' => 60])->save();

    // Discovery activity → follow-up task
    app(PipelineWorkflow::class)->move($o, $u, PipelineStage::Discovery);
    $a = new Activity;
    $a->fill(['subject' => '[TEST] Discovery call', 'type' => 'discovery', 'occurred_at' => now(), 'user_id' => $u->id, 'commercial_opportunity_id' => $o->id]);
    $a->save();
    $task = app(TaskService::class)->create($u, ['title' => '[TEST] Send summary', 'assigned_to' => $u->id, 'due_at' => now()->addDay(), 'due_timezone' => 'Europe/London'], $o);
    app(TaskService::class)->complete($task, $u, 'Sent');

    // Proposal preparation → approval
    app(PipelineWorkflow::class)->move($o, $u, PipelineStage::ProposalPreparation);
    $p = new Proposal;
    $p->fill(['title' => '[TEST] Repairs portal proposal', 'organisation_id' => $o->organisation_id, 'commercial_opportunity_id' => $o->id,
        'proposal_type' => 'software_development', 'currency' => 'GBP', 'validity_on' => today()->addDays(30),
        'executive_summary' => 'Summary.', 'scope_of_work' => 'Scope.', 'deliverables' => ['Portal']]);
    $p->save();
    app(ProposalWorkflow::class)->submitForReview($p, $u);
    $version = app(ProposalWorkflow::class)->approve($p->refresh(), $u);
    expect($p->refresh()->status)->toBe(ProposalStatus::Approved)->and($version->documentVersion)->not->toBeNull();

    // Quotation generation
    $q = new Quotation;
    $q->fill(['title' => '[TEST] Repairs portal build', 'organisation_id' => $o->organisation_id, 'commercial_opportunity_id' => $o->id, 'proposal_id' => $p->id,
        'currency' => 'GBP', 'pricing_model' => 'fixed', 'issue_on' => today(), 'validity_on' => today()->addDays(30)]);
    $q->save();
    app(QuotationWorkflow::class)->saveLines($q, $u, [['description' => 'Build', 'unit' => 'fixed', 'quantity' => '1', 'unit_price' => '38000.00']]);
    app(QuotationWorkflow::class)->submitForReview($q->refresh(), $u);
    app(QuotationWorkflow::class)->approve($q->refresh(), $u);
    app(QuotationWorkflow::class)->issue($q->refresh(), $u);
    expect($q->refresh()->status)->toBe(QuotationStatus::Issued)->and((string) $q->total)->toBe('38000.00');

    // Proposal submission recorded → negotiation
    app(ProposalWorkflow::class)->recordSubmission($p->refresh(), $u, 'Emailed PDF v1 to the client (test record)');
    app(PipelineWorkflow::class)->move($o->refresh(), $u, PipelineStage::Negotiation);
    app(ProposalWorkflow::class)->startNegotiation($p->refresh(), $u);
    app(ProposalWorkflow::class)->recordAcceptance($p->refresh(), $u, 'Written acceptance (test record)');

    // Contract execution recorded → closed won
    $c = new Contract;
    $c->fill(['title' => '[TEST] Repairs portal agreement', 'commercial_opportunity_id' => $o->id, 'organisation_id' => $o->organisation_id, 'contract_type' => 'fixed_price',
        'agreed_value' => '38000.00', 'currency' => 'GBP', 'start_on' => today(), 'end_on' => today()->addMonths(4), 'responsible_id' => $u->id]);
    $c->save();
    app(ContractWorkflow::class)->confirmExecution($c, $u, 'Signed by both parties (test record).');
    app(PipelineWorkflow::class)->move($o->refresh(), $u, PipelineStage::ClosedWon);
    expect($o->refresh()->stage)->toBe(PipelineStage::ClosedWon)->and($c->refresh()->status)->toBe(ContractStatus::Executed);

    // Updated executive dashboard
    Livewire::test(CommercialValueWidget::class)->assertSee('GBP 38,000.00');
    Livewire::test(ExecutiveStatsWidget::class)->assertOk();
    Mail::assertNotSent(CommunicationMail::class); // only the website's own enquiry acknowledgement is sent
});

it('runs a tender → linked opportunity → proposal → outcome recorded', function () {
    $this->actingAs($u = adminWithMfa());
    $buyer = crmOrganisation(['name' => '[TEST] Example Health Board']);
    $contact = crmContact(['organisation_id' => $buyer->id]);

    // Manually identified tender with organisation and contact association
    $t = new Tender;
    $t->fill(['title' => '[TEST] Booking platform', 'procuring_organisation' => '[TEST] Example Health Board', 'deadline_timezone' => 'Europe/London',
        'organisation_id' => $buyer->id, 'contact_id' => $contact->id, 'responsible_user_id' => $u->id]);
    $t->save();

    // Tender qualification → go/no-go
    $w = app(OpportunityWorkflow::class);
    foreach ([OpportunityStatus::UnderReview, OpportunityStatus::Qualification, OpportunityStatus::GoNoGo] as $s) {
        $w->move($t->refresh(), $u, $s);
    }
    $w->decide($t->refresh(), $u, true, 'Strong fit (test)', acknowledgeUnresolved: true);

    // Linked commercial opportunity
    $o = app(ProcurementLink::class)->link($t->refresh(), $u);
    expect($o->organisation_id)->toBe($buyer->id)->and($o->contact_id)->toBe($contact->id)->and($o->procurement_opportunity_id)->toBe($t->id);

    // Proposal preparation
    app(PipelineWorkflow::class)->move($o, $u, PipelineStage::ProposalPreparation);
    $p = new Proposal;
    $p->fill(['title' => '[TEST] Tender response', 'organisation_id' => $buyer->id, 'commercial_opportunity_id' => $o->id, 'proposal_type' => 'procurement_response',
        'currency' => 'GBP', 'validity_on' => today()->addDays(90), 'executive_summary' => 'Summary.', 'scope_of_work' => 'Scope.', 'deliverables' => ['Platform']]);
    $p->save();
    app(ProposalWorkflow::class)->submitForReview($p, $u);
    app(ProposalWorkflow::class)->approve($p->refresh(), $u);

    // Tender submission recorded → unsuccessful outcome recorded
    $w->move($t->refresh(), $u, OpportunityStatus::Submitted, 'Submitted on the portal (test record)', 'Portal confirmation ref TEST-1');
    app(ProposalWorkflow::class)->recordSubmission($p->refresh(), $u, 'Submitted with the tender (test record)');
    $w->move($t->refresh(), $u, OpportunityStatus::Unsuccessful, 'Buyer letter received (test record)', 'Letter ref TEST-2');
    app(PipelineWorkflow::class)->move($o->refresh(), $u, PipelineStage::ClosedLost, 'Unsuccessful tender: price');
    expect($t->refresh()->status)->toBe(OpportunityStatus::Unsuccessful)->and($o->refresh()->stage)->toBe(PipelineStage::ClosedLost)
        ->and(app(ProcurementLink::class)->suggestedStage($t))->toBe(PipelineStage::ClosedLost);
    Mail::assertNothingSent();
});

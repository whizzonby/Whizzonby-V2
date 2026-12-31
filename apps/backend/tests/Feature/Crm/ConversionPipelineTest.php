<?php

use App\Modules\BusinessDevelopment\EnquiryConversion;
use App\Modules\BusinessDevelopment\Enums\CheckOutcome;
use App\Modules\BusinessDevelopment\Enums\LeadSource;
use App\Modules\BusinessDevelopment\Enums\LeadStatus;
use App\Modules\BusinessDevelopment\Enums\PipelineStage;
use App\Modules\BusinessDevelopment\LeadWorkflow;
use App\Modules\BusinessDevelopment\Models\CommercialOpportunity;
use App\Modules\BusinessDevelopment\Models\Contact;
use App\Modules\BusinessDevelopment\Models\CrmTask;
use App\Modules\BusinessDevelopment\Models\Lead;
use App\Modules\BusinessDevelopment\Models\Organisation;
use App\Modules\BusinessDevelopment\PipelineWorkflow;
use App\Modules\BusinessDevelopment\ProcurementLink;
use App\Modules\BusinessDevelopment\Reporting\Forecasts;
use App\Modules\BusinessDevelopment\TaskService;
use App\Modules\Commercial\ContractWorkflow;
use App\Modules\Commercial\Models\Contract;
use App\Modules\Enquiries\EnquiryCategory;
use App\Modules\Enquiries\EnquiryStatus;
use App\Modules\Enquiries\Models\Enquiry;
use App\Modules\Identity\Role;
use App\Modules\Procurement\Models\Deadline;
use App\Modules\Procurement\Models\Opportunity as Tender;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;

/*
| Sprint 5 §11–§16: enquiry conversion, leads, pipeline, qualification and procurement links.
*/

beforeEach(fn () => $this->actingAs(admin()));

function convertOptions(array $overrides = []): array
{
    return $overrides + ['organisation_mode' => 'new', 'organisation_name' => '[TEST] Example Council', 'organisation_type' => 'local_authority',
        'contact_mode' => 'new', 'create' => 'lead', 'follow_up_at' => now()->addDays(2)->format('Y-m-d 10:00'), 'follow_up_timezone' => 'Europe/London'];
}

describe('enquiry conversion', function () {
    it('creates organisation, contact (with source and purpose), lead and follow-up, and keeps the enquiry', function () {
        // A website (non-procurement) enquiry: the factory's random category could otherwise be procurement.
        $enquiry = Enquiry::factory()->create(['organisation' => 'Example Council', 'full_name' => 'Ada Lovelace', 'email' => 'ada@example.gov.uk',
            'category' => EnquiryCategory::SoftwareEngineering, 'service_slug' => EnquiryCategory::SoftwareEngineering->serviceSlug()]);
        $result = app(EnquiryConversion::class)->convert($enquiry, admin(), convertOptions());

        expect($result['created'])->toBeTrue()
            ->and($result['lead']->enquiry_id)->toBe($enquiry->id)
            ->and($result['lead']->source)->toBe(LeadSource::WebsiteEnquiry)
            ->and($result['lead']->source_reference)->toBe($enquiry->reference)
            ->and($result['contact']->first_name)->toBe('Ada')->and($result['contact']->last_name)->toBe('Lovelace')
            ->and($result['contact']->source_detail)->toBe("Enquiry {$enquiry->reference}")
            ->and($result['contact']->purpose)->toContain($enquiry->reference)
            ->and($result['organisation']->name)->toBe('[TEST] Example Council');
        expect(CrmTask::query()->where('taskable_id', $result['lead']->id)->count())->toBe(1);
        // The enquiry itself is unchanged apart from moving to Under review.
        expect($enquiry->refresh()->reference)->toBe($result['lead']->source_reference)->and($enquiry->status)->toBe(EnquiryStatus::UnderReview);
    });

    it('is idempotent: repeating the conversion creates nothing new', function () {
        $enquiry = Enquiry::factory()->create();
        $first = app(EnquiryConversion::class)->convert($enquiry, admin(), convertOptions());
        $second = app(EnquiryConversion::class)->convert($enquiry, admin(), convertOptions());

        expect($second['created'])->toBeFalse()->and($second['lead']->id)->toBe($first['lead']->id)
            ->and(Lead::query()->count())->toBe(1)->and(Organisation::query()->count())->toBe(1)
            ->and(Contact::query()->count())->toBe(1)->and(CrmTask::query()->count())->toBe(1);
    });

    it('handles procurement enquiries through the same workflow and can create an opportunity directly', function () {
        $enquiry = Enquiry::factory()->create(['category' => 'procurement']);
        $result = app(EnquiryConversion::class)->convert($enquiry, admin(), convertOptions(['create' => 'opportunity']));
        expect($result['opportunity']->opportunity_type->value)->toBe('procurement')
            ->and($result['opportunity']->enquiry_id)->toBe($enquiry->id)
            ->and($result['contact']->source->value)->toBe('procurement_enquiry');
    });

    it('refuses a duplicate contact unless confirmed, refuses spam, and needs the conversion permission', function () {
        crmContact(['email' => 'dup@example.test']);
        $enquiry = Enquiry::factory()->create(['email' => 'dup@example.test']);
        expect(fn () => app(EnquiryConversion::class)->convert($enquiry, admin(), convertOptions()))->toThrow(ValidationException::class);
        expect(Organisation::query()->count())->toBe(0); // rolled back

        $spam = Enquiry::factory()->create(['status' => EnquiryStatus::Spam]);
        expect(fn () => app(EnquiryConversion::class)->convert($spam, admin(), convertOptions()))->toThrow(ValidationException::class);
        expect(fn () => app(EnquiryConversion::class)->convert(Enquiry::factory()->create(), admin(Role::ContentManager), convertOptions()))
            ->toThrow(AuthorizationException::class);
    });
});

describe('leads', function () {
    it('follows the lead lifecycle, requires a reason to disqualify, and records history', function () {
        $lead = new Lead;
        $lead->fill(['title' => 'Portal rebuild', 'source' => 'referral']);
        $lead->save();
        $wf = app(LeadWorkflow::class);
        $wf->move($lead, admin(), LeadStatus::Contacted);
        expect(fn () => $wf->move($lead, admin(), LeadStatus::Disqualified))->toThrow(ValidationException::class);
        expect(fn () => $wf->move($lead, admin(), LeadStatus::Converted))->toThrow(ValidationException::class);
        $wf->move($lead, admin(), LeadStatus::Qualifying);
        $wf->move($lead, admin(), LeadStatus::Qualified);
        expect($lead->statusHistory()->count())->toBe(3);
        expect(fn () => $lead->forceFill(['status' => LeadStatus::New])->save())->toThrow(LogicException::class);
    });

    it('converts only qualified leads, once', function () {
        $lead = new Lead;
        $lead->fill(['title' => 'Cloud migration', 'source' => 'networking_event', 'estimated_value' => '25000', 'currency' => 'GBP']);
        $lead->save();
        $wf = app(LeadWorkflow::class);
        expect(fn () => $wf->convert($lead, admin()))->toThrow(ValidationException::class);
        $wf->move($lead, admin(), LeadStatus::Qualifying);
        $wf->move($lead, admin(), LeadStatus::Qualified);
        $o1 = $wf->convert($lead, admin());
        $o2 = $wf->convert($lead->refresh(), admin());
        expect($o1->id)->toBe($o2->id)->and($lead->refresh()->status)->toBe(LeadStatus::Converted)
            ->and((string) $o1->estimated_value)->toBe('25000.00')->and($o1->lead_id)->toBe($lead->id)
            ->and(CommercialOpportunity::query()->count())->toBe(1);
    });
});

describe('pipeline', function () {
    it('records every transition and needs reasons for lost and withdrawn', function () {
        $o = crmOpportunity();
        $wf = app(PipelineWorkflow::class);
        $wf->move($o, admin(), PipelineStage::Discovery);
        expect(fn () => $wf->move($o, admin(), PipelineStage::ClosedLost))->toThrow(ValidationException::class);
        $wf->move($o, admin(), PipelineStage::ClosedLost, 'Budget withdrawn by the client');
        expect($o->refresh()->stage)->toBe(PipelineStage::ClosedLost)->and($o->closed_at)->not->toBeNull()
            ->and($o->stageHistory()->count())->toBe(3)
            ->and(fn () => $wf->move($o, admin(), PipelineStage::Discovery))->toThrow(ValidationException::class);
        $wf->reopen($o, admin(), 'Client re-engaged');
        expect($o->refresh()->stage)->toBe(PipelineStage::Qualification)->and($o->closed_at)->toBeNull();
    });

    it('needs commercial evidence or an executed contract to close as won', function () {
        $o = crmOpportunity();
        $wf = app(PipelineWorkflow::class);
        expect(fn () => $wf->move($o, admin(), PipelineStage::ClosedWon))->toThrow(ValidationException::class);

        $c = new Contract;
        $c->fill(['title' => 'Build', 'contract_type' => 'fixed_price', 'commercial_opportunity_id' => $o->id, 'start_on' => today()]);
        $c->save();
        app(ContractWorkflow::class)->confirmExecution($c, admin(), 'Signed by both parties on 2 Jan; copy held in the commercial documents.');
        $wf->move($o, admin(), PipelineStage::ClosedWon);
        expect($o->refresh()->stage)->toBe(PipelineStage::ClosedWon)->and($o->won_evidence)->toContain('Executed contract');
    });

    it('creates a 12-criterion checklist that informs, but never makes, the qualification decision', function () {
        $o = crmOpportunity();
        expect($o->qualificationItems()->count())->toBe(12);
        $o->qualificationItems()->get()->each(fn ($i) => $i->update(['outcome' => CheckOutcome::Met]));
        expect($o->refresh()->qualification_decision)->toBeNull(); // all met, still not qualified automatically

        $o->qualificationItems()->first()->update(['outcome' => CheckOutcome::NotMet]);
        expect(fn () => app(PipelineWorkflow::class)->decideQualification($o, admin(Role::ProcurementManager), true, 'ok'))->toThrow(AuthorizationException::class);
        app(PipelineWorkflow::class)->decideQualification($o, admin(), true, 'Strong fit despite one gap.');
        expect($o->refresh()->qualification_decision)->toBe('qualified')->and($o->qualification_note)->toContain('Outstanding at decision');
    });

    it('never sets probability automatically', function () {
        expect(crmOpportunity(['estimated_value' => '10000', 'currency' => 'GBP'])->probability)->toBeNull();
    });
});

describe('procurement integration', function () {
    function tender(array $attributes = []): Tender
    {
        $t = new Tender;
        $t->fill($attributes + ['title' => '[TEST] Tender', 'procuring_organisation' => 'Example Council', 'deadline_timezone' => 'Europe/London',
            'estimated_value' => '500000', 'currency' => 'GBP']);
        $t->save();

        return $t;
    }

    it('links a tender only after a go decision, once, and the commercial opportunity owns the value', function () {
        $t = tender();
        expect(fn () => app(ProcurementLink::class)->link($t, admin()))->toThrow(ValidationException::class);

        $t->forceFill(['decision' => 'go', 'decision_by' => admin()->id, 'decision_at' => now()])->saveQuietly();
        $o1 = app(ProcurementLink::class)->link($t->refresh(), admin());
        $o2 = app(ProcurementLink::class)->link($t, admin());
        expect($o1->id)->toBe($o2->id)->and($o1->procurement_opportunity_id)->toBe($t->id)->and($o1->estimated_value)->toBeNull();

        // The tender's published value is never added to the pipeline: only the opportunity's own estimate counts.
        expect(app(Forecasts::class)->summary()['open'])->toBe([]);
        $o1->update(['estimated_value' => '120000', 'currency' => 'GBP', 'probability' => 25]);
        $f = app(Forecasts::class)->summary();
        expect($f['open'])->toBe(['GBP' => '120000.00'])->and($f['weighted'])->toBe(['GBP' => '30000.00']);
    });

    it('suggests (never applies) the pipeline stage for a tender status', function () {
        $t = tender();
        $t->forceFill(['status' => 'submitted'])->saveQuietly();
        expect(app(ProcurementLink::class)->suggestedStage($t->refresh()))->toBe(PipelineStage::ProposalSubmitted);
    });
});

describe('follow-up deadlines', function () {
    it('gives each open task a managed deadline that stops when the task is completed', function () {
        $task = app(TaskService::class)->create(admin(), ['title' => 'Call back', 'due_at' => now()->addDay()->format('Y-m-d H:i'), 'due_timezone' => 'Africa/Accra']);
        $d = Deadline::query()->where('deadlineable_type', $task->getMorphClass())->where('deadlineable_id', $task->id)->firstOrFail();
        expect($d->timezone)->toBe('Africa/Accra')->and($d->cancelled_at)->toBeNull();
        app(TaskService::class)->complete($task, admin(), 'Done');
        expect($d->refresh()->completed_at)->not->toBeNull();
    });
});

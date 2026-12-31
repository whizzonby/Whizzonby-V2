<?php

use App\Filament\Pages\Administration\ApprovalPolicies;
use App\Filament\Pages\Administration\NotificationPreferences;
use App\Filament\Pages\Crm\SalesPipelineBoard;
use App\Filament\Resources\Enquiries\Pages\ViewEnquiry;
use App\Filament\Resources\Procurement\Opportunities\Pages\EditOpportunity;
use App\Filament\Widgets\Crm\CommercialValueWidget;
use App\Filament\Widgets\Crm\ExecutiveStatsWidget;
use App\Modules\BusinessDevelopment\Enums\PipelineStage;
use App\Modules\BusinessDevelopment\Models\CommercialOpportunity;
use App\Modules\BusinessDevelopment\Models\CrmTask;
use App\Modules\BusinessDevelopment\Models\Lead;
use App\Modules\BusinessDevelopment\TaskService;
use App\Modules\Enquiries\Models\Enquiry;
use App\Modules\Identity\Approvals\ApprovalDomain;
use App\Modules\Identity\Approvals\ApprovalPolicy;
use App\Modules\Identity\Role;
use App\Modules\Notifications\NotificationPreference;
use App\Modules\Procurement\Models\Opportunity as Tender;
use Database\Seeders\ContentSeeder;
use Database\Seeders\CrmSeeder;
use Livewire\Livewire;

/*
| Sprint 5: admin screens render for the right roles, with and without data, and the
| cross-module actions (enquiry conversion, tender linking, pipeline moves) work end to end.
*/

beforeEach(function () {
    $this->seed(ContentSeeder::class);
    $this->seed(CrmSeeder::class);
});

$paths = ['', 'business-development', 'business-development/organisations', 'business-development/contacts', 'business-development/leads',
    'business-development/opportunities', 'business-development/pipeline-board', 'business-development/activities', 'business-development/tasks',
    'business-development/calendar', 'business-development/communications', 'business-development/email-templates',
    'commercial/proposals', 'commercial/quotations', 'commercial/contracts', 'commercial/documents', 'commercial/tax-rates',
    'partnerships/partners', 'partnerships/collaboration-opportunities',
    'reports/pipeline', 'reports/lead-sources', 'reports/proposals', 'reports/forecast',
    'my-notifications', 'approval-policies'];

it('renders every Sprint 5 admin screen when empty', function () use ($paths) {
    $this->actingAs(adminWithMfa());
    foreach ($paths as $path) {
        $this->get('/admin/'.$path)->assertOk();
    }
});

it('renders every Sprint 5 admin screen with records', function () use ($paths) {
    $this->actingAs($u = adminWithMfa());
    $org = crmOrganisation(['name' => '[TEST] Council']);
    $o = crmOpportunity(['organisation_id' => $org->id, 'estimated_value' => '12000.00', 'currency' => 'GBP', 'probability' => 40], $u);
    app(TaskService::class)->create($u, ['title' => '[TEST] Call back', 'assigned_to' => $u->id, 'due_at' => now()->addDay(), 'due_timezone' => 'Europe/London'], $o);
    foreach ($paths as $path) {
        $this->get('/admin/'.$path)->assertOk();
    }
    $this->get('/admin/business-development/opportunities/'.$o->getRouteKey())->assertOk()->assertSee($o->reference);
    $this->get('/admin/business-development/organisations/'.$org->getRouteKey().'/edit')->assertOk();
});

it('keeps CRM and commercial screens from a Content Manager', function () {
    $this->actingAs(adminWithMfa(Role::ContentManager));
    foreach (['business-development/leads', 'business-development/opportunities', 'business-development/pipeline-board', 'commercial/proposals',
        'commercial/quotations', 'commercial/contracts', 'commercial/documents', 'reports/pipeline', 'reports/forecast', 'approval-policies'] as $path) {
        $this->get('/admin/'.$path)->assertForbidden();
    }
});

it('shows the executive dashboard values per currency without adding them together', function () {
    $this->actingAs($u = adminWithMfa());
    crmOpportunity(['estimated_value' => '1000.00', 'currency' => 'GBP', 'probability' => 50], $u);
    crmOpportunity(['estimated_value' => '2000.00', 'currency' => 'USD', 'probability' => 50], $u);
    Livewire::test(CommercialValueWidget::class)->assertSee('GBP 1,000.00')->assertSee('USD 2,000.00')->assertDontSee('3,000.00')->assertSee('Not tracked here');
});

it('moves an opportunity from the accessible pipeline board but never closes it there', function () {
    $this->actingAs($u = adminWithMfa());
    $o = crmOpportunity([], $u);
    Livewire::test(SalesPipelineBoard::class)->set("targets.{$o->id}", PipelineStage::Discovery->value)->call('move', $o->id)
        ->assertSet('announcement', "{$o->reference} moved to Discovery.");
    expect($o->refresh()->stage)->toBe(PipelineStage::Discovery);
    Livewire::test(SalesPipelineBoard::class)->set("targets.{$o->id}", PipelineStage::ClosedWon->value)->call('move', $o->id);
    expect($o->refresh()->stage)->toBe(PipelineStage::Discovery);
});

it('converts an enquiry to a lead once from the enquiry screen', function () {
    $this->actingAs($u = adminWithMfa());
    $e = Enquiry::factory()->create(['organisation' => '[TEST] Water Board']);
    $data = ['create' => 'lead', 'organisation_mode' => 'new', 'organisation_name' => '[TEST] Water Board', 'contact_mode' => 'new', 'assigned_to' => $u->id];
    Livewire::test(ViewEnquiry::class, ['record' => $e->getRouteKey()])->callAction('convert', data: $data)->assertHasNoActionErrors();
    expect(Lead::query()->where('enquiry_id', $e->id)->count())->toBe(1);
    Livewire::test(ViewEnquiry::class, ['record' => $e->getRouteKey()])->assertActionHidden('convert')->assertActionVisible('viewConverted');
});

it('links a tender with a go decision to the pipeline exactly once', function () {
    $this->actingAs($u = adminWithMfa());
    $t = new Tender;
    $t->fill(['title' => '[TEST] Tender', 'procuring_organisation' => 'Example Council', 'deadline_timezone' => 'Europe/London']);
    $t->save();
    $t->forceFill(['decision' => 'go', 'decision_by' => $u->id, 'decision_at' => now()])->saveQuietly();
    Livewire::test(EditOpportunity::class, ['record' => $t->getRouteKey()])->callAction('pipeline');
    Livewire::test(EditOpportunity::class, ['record' => $t->getRouteKey()])->callAction('pipeline');
    expect(CommercialOpportunity::query()->where('procurement_opportunity_id', $t->id)->count())->toBe(1);
});

it('saves personal notification preferences', function () {
    $this->actingAs($u = adminWithMfa(Role::BusinessDevelopmentManager));
    Livewire::test(NotificationPreferences::class)->set('prefs.task_assigned.email', true)->call('save');
    expect(NotificationPreference::query()->where(['user_id' => $u->id, 'type' => 'task_assigned'])->value('email'))->toBeTrue();
});

it('lets only an approval-policy manager turn on four-eyes approval', function () {
    $this->actingAs(adminWithMfa(Role::BusinessDevelopmentManager));
    $this->get('/admin/approval-policies')->assertForbidden();
    $this->actingAs(adminWithMfa());
    Livewire::test(ApprovalPolicies::class)->set('policies.proposals.four_eyes', true)->call('save');
    expect(ApprovalPolicy::query()->where('domain', ApprovalDomain::Proposals->value)->value('four_eyes'))->toBeTrue();
});

it('shows the follow-up calendar to the task owner', function () {
    $this->actingAs($u = adminWithMfa(Role::BusinessDevelopmentManager));
    app(TaskService::class)->create($u, ['title' => '[TEST] Calendar item', 'assigned_to' => $u->id, 'due_at' => now('Europe/London')->setTime(10, 0), 'due_timezone' => 'Europe/London']);
    expect(CrmTask::query()->count())->toBe(1);
    $this->get('/admin/business-development/calendar')->assertOk()->assertSee('[TEST] Calendar item');
});

it('renders the dashboard widgets with real counts only', function () {
    $this->actingAs($u = adminWithMfa());
    crmOpportunity([], $u);
    Livewire::test(ExecutiveStatsWidget::class)->assertOk()->assertSee('Active opportunities')->assertDontSee('%');
    $this->actingAs(adminWithMfa(Role::ContentManager));
    expect(CommercialValueWidget::canView())->toBeFalse();
});

it('caps pipeline board cards per stage but counts and totals every opportunity, per currency', function () {
    $this->actingAs($u = adminWithMfa());
    foreach (range(1, SalesPipelineBoard::CARDS_PER_STAGE + 3) as $i) {
        crmOpportunity(['title' => "[TEST] Volume {$i}", 'estimated_value' => '100.00', 'currency' => $i === 1 ? 'USD' : 'GBP'], $u);
    }
    $total = SalesPipelineBoard::CARDS_PER_STAGE + 3;
    Livewire::test(SalesPipelineBoard::class)
        ->assertSee('New opportunity')->assertSee("({$total})")
        ->assertSee('GBP '.number_format(($total - 1) * 100, 2))->assertSee('USD 100.00')
        ->assertSee("View all {$total} in the list");
});

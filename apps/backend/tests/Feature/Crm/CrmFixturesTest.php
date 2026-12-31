<?php

use App\Modules\BusinessDevelopment\Enums\PipelineStage;
use App\Modules\BusinessDevelopment\Models\CommercialOpportunity;
use App\Modules\BusinessDevelopment\Models\CrmTask;
use App\Modules\BusinessDevelopment\Models\Lead;
use App\Modules\BusinessDevelopment\Models\Organisation;
use App\Modules\Commercial\Enums\ContractStatus;
use App\Modules\Commercial\Enums\ProposalStatus;
use App\Modules\Commercial\Enums\QuotationStatus;
use App\Modules\Commercial\Models\Contract;
use App\Modules\Commercial\Models\Proposal;
use App\Modules\Commercial\Models\Quotation;
use App\Modules\Enquiries\Models\Enquiry;
use App\Modules\Identity\Role;
use App\Modules\Settings\Models\SiteSetting;
use Database\Seeders\ContentSeeder;
use Database\Seeders\CrmSeeder;
use Illuminate\Support\Facades\Storage;

/*
| Sprint 5 §45: labelled CRM fixtures are created through the real workflows, and removal leaves
| nothing behind.
*/

beforeEach(function () {
    Storage::fake('local');
    Storage::fake('commercial_documents');
    $this->seed(ContentSeeder::class);
    $this->seed(CrmSeeder::class);
    admin(Role::SuperAdministrator);
});

it('creates the ten labelled scenarios and removes them completely', function () {
    $before = ['settings' => SiteSetting::query()->count(), 'enquiries' => Enquiry::query()->count()];
    $this->artisan('crm:fixtures')->assertSuccessful();

    expect(Organisation::query()->where('name', 'not like', '[DEV FIXTURE]%')->count())->toBe(0)
        ->and(Organisation::query()->where('is_fixture', false)->count())->toBe(0)
        ->and(Lead::query()->where('status', 'qualified')->count())->toBe(1)
        ->and(CommercialOpportunity::query()->where('stage', PipelineStage::ClosedWon)->count())->toBe(1)
        ->and(CommercialOpportunity::query()->whereNotNull('procurement_opportunity_id')->count())->toBe(1)
        ->and(Proposal::query()->where('status', ProposalStatus::Draft)->count())->toBe(1)
        ->and(Proposal::query()->where('status', ProposalStatus::Accepted)->count())->toBe(1)
        ->and(Proposal::query()->where('status', ProposalStatus::InReview)->count())->toBe(1)
        ->and(Quotation::query()->where('status', QuotationStatus::Issued)->count())->toBe(1)
        ->and(Contract::query()->where('status', ContractStatus::Executed)->count())->toBe(1)
        ->and(CrmTask::query()->overdue()->count())->toBe(1)
        ->and(Storage::disk('commercial_documents')->allFiles())->not->toBeEmpty();

    $this->artisan('crm:fixtures')->assertFailed();
    $this->artisan('crm:fixtures --remove')->assertSuccessful();

    expect(Organisation::query()->count())->toBe(0)->and(CommercialOpportunity::query()->count())->toBe(0)
        ->and(Proposal::query()->count())->toBe(0)->and(Quotation::query()->count())->toBe(0)->and(Contract::query()->count())->toBe(0)
        ->and(CrmTask::query()->count())->toBe(0)->and(Lead::query()->count())->toBe(0)
        ->and(Enquiry::query()->count())->toBe($before['enquiries'])->and(SiteSetting::query()->count())->toBe($before['settings'])
        ->and(Storage::disk('commercial_documents')->allFiles())->toBe([])
        ->and(DB::table('procurement_deadlines')->count())->toBe(0)
        ->and(DB::table('commercial_documents')->count())->toBe(0);
});

it('adds labelled volume records for performance measurement', function () {
    $this->artisan('crm:fixtures --volume=5')->assertSuccessful();
    expect(Organisation::query()->where('name', 'like', '[DEV FIXTURE] Volume%')->count())->toBe(5);
    $this->artisan('crm:fixtures --remove')->assertSuccessful();
    expect(Organisation::query()->count())->toBe(0);
});

it('refuses to run in production', function () {
    app()->detectEnvironment(fn () => 'production');
    $this->artisan('crm:fixtures')->assertFailed();
    expect(Organisation::query()->count())->toBe(0);
});

it('never deletes a company fact that was changed after the fixtures were created (Sprint 6 fix)', function () {
    $this->artisan('crm:fixtures')->assertSuccessful();
    // The owner then enters and verifies the real legal name in the admin.
    $s = SiteSetting::query()->where(['group' => 'legal', 'key' => 'legal_name'])->firstOrFail();
    $s->value = 'Real Company Ltd';
    $s->save();
    $this->artisan('crm:fixtures --remove')->assertSuccessful();
    expect(SiteSetting::query()->where(['group' => 'legal', 'key' => 'legal_name'])->value('value'))->toBe('Real Company Ltd');
});

it('still recognises fixture values in ledgers written before the fix', function () {
    $s = new SiteSetting;
    $s->forceFill(['group' => 'legal', 'key' => 'legal_name', 'value' => '[DEV FIXTURE] Whizzonby Example Ltd']);
    expect(SiteSetting::stillFixtureValue($s, ['previous' => null]))->toBeTrue();
    $s->value = 'Whizzonby Ltd.';
    expect(SiteSetting::stillFixtureValue($s, ['previous' => null]))->toBeFalse();
});

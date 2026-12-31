<?php

use App\Filament\Resources\Procurement\CapabilityStatements\Pages\CreateCapabilityStatement;
use App\Filament\Resources\Procurement\CapabilityStatements\Pages\EditCapabilityStatement;
use App\Filament\Resources\Procurement\DocumentRequests\Pages\ViewDocumentRequest;
use App\Filament\Resources\Procurement\Documents\Pages\EditProcurementDocument;
use App\Filament\Resources\Procurement\Documents\RelationManagers\VersionsRelationManager;
use App\Filament\Resources\Procurement\Enquiries\Pages\ViewProcurementEnquiry;
use App\Filament\Resources\Procurement\Opportunities\Pages\CreateOpportunity;
use App\Filament\Resources\Procurement\Opportunities\Pages\EditOpportunity;
use App\Modules\Enquiries\EnquiryCategory;
use App\Modules\Enquiries\Models\Enquiry;
use App\Modules\Identity\Role;
use App\Modules\Procurement\DocumentRequestService;
use App\Modules\Procurement\DocumentWorkflow;
use App\Modules\Procurement\Enums\OpportunityStatus;
use App\Modules\Procurement\Enums\RequestStatus;
use App\Modules\Procurement\Enums\ScanStatus;
use App\Modules\Procurement\Models\CapabilityStatement;
use App\Modules\Procurement\Models\CapabilityStatementTemplate;
use App\Modules\Procurement\Models\ComplianceTopic;
use App\Modules\Procurement\Models\DocumentVersion;
use App\Modules\Procurement\Models\InsurancePolicy;
use App\Modules\Procurement\Models\Opportunity;
use App\Modules\Procurement\Models\ProcurementDocument;
use App\Modules\Procurement\Models\ReadinessRequirement;
use App\Modules\Procurement\Models\SupplierCredential;
use App\Modules\Procurement\Models\SupplierRegistration;
use Database\Seeders\ContentSeeder;
use Database\Seeders\ProcurementSeeder;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

/*
| Sprint 4: admin screens (rendering and key actions), the procurement enquiry workflow and
| remediation regressions.
*/

beforeEach(function () {
    Filament::setCurrentPanel('admin');
    Storage::fake('procurement_documents');
    Mail::fake();
});

/** @return array<string,mixed> */
function procurementEnquiry(array $overrides = []): array
{
    return $overrides + [
        'full_name' => 'Ada Buyer', 'email' => 'ada@example.test', 'organisation' => 'Example Council',
        'organisation_type' => 'local_authority', 'job_title' => 'Digital lead', 'country' => 'GB',
        'requirement_type' => 'tender_opportunity', 'services' => ['software-engineering', 'cloud-devops'],
        'opportunity_title' => 'Case management replacement', 'tender_reference' => 'EC-2027-014',
        'estimated_value' => '250000', 'currency' => 'GBP', 'submission_deadline' => today()->addMonth()->toDateString(),
        'procurement_stage' => 'tender_open', 'engagement_model' => 'fixed_scope',
        'description' => 'We are replacing a legacy case management system and would like to discuss your approach.',
        'privacy_acknowledged' => true, 'form_elapsed_ms' => 12000,
    ];
}

describe('procurement enquiries', function () {
    it('stores a procurement enquiry in the existing enquiries module with structured details', function () {
        $this->seed(ContentSeeder::class);
        $ref = $this->postJson('/api/v1/procurement/enquiries', procurementEnquiry())->assertCreated()->json('data.reference');

        $e = Enquiry::query()->where('reference', $ref)->with('procurementDetail')->firstOrFail();
        expect($e->category)->toBe(EnquiryCategory::Procurement)->and($e->source)->toBe('procurement_enquiry')
            ->and($e->procurementDetail->tender_reference)->toBe('EC-2027-014')
            ->and($e->procurementDetail->service_slugs)->toBe(['software-engineering', 'cloud-devops'])
            ->and($e->procurementDetail->lines())->toHaveKey('Estimated value (buyer\'s figure)');
    });

    it('requires only what an initial conversation needs', function () {
        $this->seed(ContentSeeder::class);
        $minimal = array_intersect_key(procurementEnquiry(), array_flip(['full_name', 'email', 'organisation', 'organisation_type', 'country', 'requirement_type', 'description', 'privacy_acknowledged']));
        $this->postJson('/api/v1/procurement/enquiries', $minimal)->assertCreated();
    });

    it('validates values, currencies and deadlines', function () {
        $this->seed(ContentSeeder::class);
        $this->postJson('/api/v1/procurement/enquiries', procurementEnquiry(['estimated_value' => '1,000', 'currency' => null, 'submission_deadline' => '2020-01-01',
            'organisation_type' => 'spy-agency', 'services' => ['made-up-service']]))
            ->assertStatus(422)->assertJsonStructure(['error' => ['details' => ['estimated_value', 'organisation_type', 'services.0', 'submission_deadline']]]);
    });

    it('can be recorded as an internal opportunity linked to the enquiry', function () {
        $this->seed(ContentSeeder::class);
        $ref = $this->postJson('/api/v1/procurement/enquiries', procurementEnquiry())->json('data.reference');
        $e = Enquiry::query()->where('reference', $ref)->firstOrFail();
        $this->actingAs(adminWithMfa());

        Livewire::test(ViewProcurementEnquiry::class, ['record' => $e->getRouteKey()])->callAction('createOpportunity');
        $o = Opportunity::query()->firstOrFail();
        expect($o->enquiry_id)->toBe($e->id)->and($o->tender_reference)->toBe('EC-2027-014')->and($o->status)->toBe(OpportunityStatus::Identified);
    });
});

describe('admin screens', function () {
    it('renders the document editor and runs the security review from the versions tab', function () {
        $this->actingAs($u = adminWithMfa());
        $doc = procurementDocument([], 'draft', actor: $u);
        $version = $doc->versions()->firstOrFail();

        Livewire::test(EditProcurementDocument::class, ['record' => $doc->getRouteKey()])->assertOk();
        Livewire::test(VersionsRelationManager::class, ['ownerRecord' => $doc, 'pageClass' => EditProcurementDocument::class])
            ->assertCanSeeTableRecords([$version])
            ->callTableAction('securityReview', $version, data: ['outcome' => 'cleared', 'note' => 'Opened in a sandbox, no active content'])
            ->assertNotified('Security review recorded');
        expect($version->refresh()->scan_status)->toBe(ScanStatus::Cleared);
    });

    it('hides approval from users who may only prepare documents', function () {
        $this->actingAs($pm = adminWithMfa(Role::ProcurementManager));
        $doc = procurementDocument([], 'cleared');
        $v = $doc->versions()->firstOrFail();
        app(DocumentWorkflow::class)->submit($v, $pm);

        Livewire::test(VersionsRelationManager::class, ['ownerRecord' => $doc, 'pageClass' => EditProcurementDocument::class])
            ->assertTableActionHidden('approve', $v)->assertTableActionVisible('return', $v);
    });

    it('approves a document request from the admin and issues a grant', function () {
        $this->actingAs(adminWithMfa());
        $doc = procurementDocument(['visibility' => 'on_request']);
        $r = app(DocumentRequestService::class)->submit($doc, ['full_name' => 'Ada', 'email' => 'ada@example.test', 'organisation' => 'Org',
            'purpose' => 'For a tender evaluation we are running.'], 'h')['request'];

        Livewire::test(ViewDocumentRequest::class, ['record' => $r->getRouteKey()])
            ->assertSee('For a tender evaluation')
            ->callAction('approve', data: ['ttl_days' => 7, 'max_downloads' => 3]);
        expect($r->refresh()->status)->toBe(RequestStatus::Approved)
            ->and($r->grants()->firstOrFail()->max_downloads)->toBe(3);
    });

    it('creates a capability statement from a template with its suggested content', function () {
        $this->seed([ContentSeeder::class, ProcurementSeeder::class]);
        $this->actingAs(adminWithMfa());
        $t = CapabilityStatementTemplate::query()->where('key', 'cloud-devops')->firstOrFail();

        Livewire::test(CreateCapabilityStatement::class)
            ->fillForm(['capability_statement_template_id' => $t->id])
            ->assertSchemaStateSet(['title' => $t->name, 'positioning' => $t->focus])
            ->set('data.slug', 'cloud-statement')
            ->call('create')->assertHasNoFormErrors();
        $s = CapabilityStatement::query()->firstOrFail();
        expect($s->services()->pluck('slug')->all())->toEqualCanonicalizing(['cloud-devops', 'managed-services']);

        Livewire::test(EditCapabilityStatement::class, ['record' => $s->getRouteKey()])->assertOk()->assertActionVisible('preview');
        $this->get(route('filament.admin.procurement-files.statement-preview', ['statement' => $s->id]))
            ->assertOk()->assertHeader('Content-Type', 'application/pdf')->assertHeader('X-Robots-Tag', 'noindex, nofollow, noarchive');
    });

    it('records opportunities with deadlines in the buyer\'s timezone and a go decision', function () {
        $this->actingAs(adminWithMfa());
        Livewire::test(CreateOpportunity::class)
            ->fillForm(['title' => 'Portal rebuild', 'procuring_organisation' => 'City Council', 'priority' => 'high',
                'deadline_timezone' => 'Asia/Tokyo', 'submission_deadline' => '2027-05-01 17:00'])
            ->call('create')->assertHasNoFormErrors();
        $o = Opportunity::query()->firstOrFail();
        expect($o->submission_deadline->utc()->format('Y-m-d H:i'))->toBe('2027-05-01 08:00');

        foreach ([OpportunityStatus::UnderReview, OpportunityStatus::Qualification, OpportunityStatus::GoNoGo] as $s) {
            Livewire::test(EditOpportunity::class, ['record' => $o->getRouteKey()])->callAction('move', data: ['to' => $s->value]);
        }
        Livewire::test(EditOpportunity::class, ['record' => $o->getRouteKey()])
            ->callAction('decide', data: ['decision' => 'go', 'rationale' => 'Strong fit with our platform work']);
        expect($o->refresh()->status)->toBe(OpportunityStatus::PreparingResponse);
    });

    it('renders every procurement list page for a Super Administrator', function () {
        $this->actingAs(adminWithMfa());
        foreach (['procurement', 'procurement/opportunities', 'procurement/enquiries', 'procurement/document-requests', 'procurement/documents',
            'procurement/capability-statements', 'procurement/supplier-registrations', 'procurement/credentials', 'procurement/insurance',
            'procurement/readiness', 'procurement/compliance', 'procurement/deadlines'] as $path) {
            $this->get('/admin/'.$path)->assertOk();
        }
    });
});

describe('Sprint 3 remediation', function () {
    it('links the Filament font stylesheet with forward slashes (no 404 on Windows)', function () {
        $html = $this->get('/admin/login')->assertOk()->getContent();
        expect($html)->toContain('fonts/filament/filament/inter/index.css')->not->toContain('inter\\index.css');
    });

    it('answers HEAD requests for invalid preview tokens with 404 so the website can send a real status', function () {
        config(['whizzonby.internal_api_token' => 'test-internal-token']);
        $this->call('HEAD', '/api/v1/preview/'.str_repeat('b', 64), server: ['HTTP_X_INTERNAL_TOKEN' => 'test-internal-token'])->assertNotFound();
        $this->call('HEAD', '/api/v1/procurement/access/'.str_repeat('b', 64), server: ['HTTP_X_INTERNAL_TOKEN' => 'test-internal-token'])->assertNotFound();
    });
});

it('lists procurement pages in the sitemap only when they have published content', function () {
    $this->seed(ContentSeeder::class);
    $paths = collect($this->getJson('/api/v1/site/sitemap')->json('data'))->pluck('path');
    expect($paths)->toContain('/procurement', '/procurement/capabilities', '/procurement/tender-collaboration', '/procurement/enquiry')
        ->not->toContain('/procurement/documents')->not->toContain('/procurement/supplier-profile')->not->toContain('/procurement/compliance');

    procurementDocument(['visibility' => 'public']);
    expect(collect($this->getJson('/api/v1/site/sitemap')->json('data'))->pluck('path'))->toContain('/procurement/documents');
});

it('does not seed any registrations, credentials, insurance, documents or opportunities', function () {
    $this->seed(ProcurementSeeder::class);
    foreach ([SupplierRegistration::class, SupplierCredential::class,
        InsurancePolicy::class, ProcurementDocument::class, Opportunity::class] as $model) {
        expect($model::query()->count())->toBe(0);
    }
    expect(ReadinessRequirement::query()->where('status', '!=', 'missing')->count())->toBe(0)
        ->and(ComplianceTopic::query()->where('status', '!=', 'draft')->count())->toBe(0)
        ->and(DocumentVersion::query()->count())->toBe(0);
});

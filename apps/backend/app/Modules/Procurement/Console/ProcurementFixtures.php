<?php

namespace App\Modules\Procurement\Console;

use App\Modules\Content\Models\Service;
use App\Modules\Enquiries\EnquiryService;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Role;
use App\Modules\Procurement\CapabilityStatements;
use App\Modules\Procurement\DocumentRequestService;
use App\Modules\Procurement\DocumentStorage;
use App\Modules\Procurement\DocumentWorkflow;
use App\Modules\Procurement\Enums\CheckOutcome;
use App\Modules\Procurement\Enums\ComplianceStatus;
use App\Modules\Procurement\Enums\OpportunityStatus;
use App\Modules\Procurement\Enums\QualificationArea;
use App\Modules\Procurement\Enums\VerificationStatus;
use App\Modules\Procurement\Models\CapabilityStatement;
use App\Modules\Procurement\Models\CapabilityStatementTemplate;
use App\Modules\Procurement\Models\ComplianceTopic;
use App\Modules\Procurement\Models\DocumentVersion;
use App\Modules\Procurement\Models\EnquiryProcurementDetail;
use App\Modules\Procurement\Models\InsurancePolicy;
use App\Modules\Procurement\Models\Opportunity;
use App\Modules\Procurement\Models\OpportunityRequirement;
use App\Modules\Procurement\Models\ProcurementDocument;
use App\Modules\Procurement\Models\SupplierCredential;
use App\Modules\Procurement\Models\SupplierRegistration;
use App\Modules\Procurement\OpportunityWorkflow;
use App\Modules\Procurement\PublicProcurement;
use App\Modules\Settings\Models\SiteSetting;
use App\Modules\Settings\PublicSettings;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Development fixtures for the procurement centre (never in production).
 *
 *   php artisan procurement:fixtures            Creates "[DEV FIXTURE]" company facts (only where none
 *                                               exist), documents, a published capability statement,
 *                                               supplier records, opportunities and requests, run
 *                                               through the real workflows, for screenshots and E2E tests.
 *   php artisan procurement:fixtures --remove   Removes everything it created and restores the
 *                                               previous state of any company setting it touched.
 *
 * Every visible value is labelled "[DEV FIXTURE]" or uses the reserved example.test domain, and
 * fixture records carry is_fixture, which keeps them out of production public pages.
 */
class ProcurementFixtures extends Command
{
    protected $signature = 'procurement:fixtures {--remove}';

    protected $description = 'Create or remove clearly labelled procurement development fixtures (not available in production)';

    public const PREFIX = '[DEV FIXTURE] ';

    private const LEDGER = 'procurement-fixtures.json';

    public function handle(): int
    {
        if (app()->isProduction()) {
            $this->error('Procurement fixtures are never created in production.');

            return self::FAILURE;
        }
        if ($this->option('remove')) {
            $this->remove();

            return self::SUCCESS;
        }
        if (Storage::disk('local')->exists(self::LEDGER)) {
            $this->warn('Fixtures already exist. Run with --remove first.');

            return self::FAILURE;
        }

        $actor = User::role(Role::SuperAdministrator->value)->orderBy('id')->firstOrFail();
        auth()->setUser($actor);
        $ledger = ['settings' => [], 'documents' => [], 'statements' => [], 'registrations' => [], 'credentials' => [], 'insurance' => [],
            'opportunities' => [], 'enquiries' => [], 'requests' => [], 'compliance' => []];

        DB::transaction(function () use ($actor, &$ledger) {
            $this->settings($ledger);
            $this->documents($actor, $ledger);
            $this->supplierRecords($ledger);
            $this->compliance($ledger);
            $this->statement($actor, $ledger);
            $this->opportunities($actor, $ledger);
            $this->requests($actor, $ledger);
        });

        Storage::disk('local')->put(self::LEDGER, (string) json_encode($ledger, JSON_PRETTY_PRINT));
        PublicProcurement::bump();
        $this->info('Procurement fixtures created. Remove them with: php artisan procurement:fixtures --remove');

        return self::SUCCESS;
    }

    /** @param array<string,mixed> $ledger */
    private function settings(array &$ledger): void
    {
        $facts = [
            ['legal', 'legal_name', self::PREFIX.'Whizzonby Example Ltd'],
            ['legal', 'company_type', 'Private limited company'],
            ['legal', 'company_number', '00000000'],
            ['company', 'country_of_incorporation', 'United Kingdom'],
            ['legal', 'registered_office', self::PREFIX."1 Example Street\nLondon\nEX1 1EX"],
            ['company', 'description', self::PREFIX.'A technology consulting and engineering company that designs, builds, secures and supports software and cloud systems.'],
            ['company', 'website', 'https://example.test'],
            ['company', 'intended_markets', self::PREFIX.'United Kingdom; West Africa; international development programmes'],
            ['contact', 'procurement_contact', self::PREFIX.'Bid and procurement team'],
            ['contact', 'procurement_email', 'procurement@example.test'],
        ];
        foreach ($facts as [$group, $key, $value]) {
            $s = SiteSetting::query()->firstOrNew(['group' => $group, 'key' => $key]);
            if ($s->exists && $s->isPublished()) {
                continue; // never overwrite a real, published fact
            }
            $ledger['settings'][] = ['group' => $group, 'key' => $key, 'previous' => $s->exists ? $s->only(['value', 'is_public', 'is_verified']) : null, 'fixture' => $value];
            $s->value = $value;
            $s->save();
            $s->forceFill(['is_verified' => true, 'is_public' => true])->save();
        }
    }

    /** @param array<string,mixed> $ledger */
    private function documents(User $actor, array &$ledger): void
    {
        $workflow = app(DocumentWorkflow::class);
        $specs = [
            ['fixture-information-security-policy', 'Information security policy', 'policy', 'public', false, 'How information is protected across our engineering work.'],
            ['fixture-data-protection-policy', 'Data protection policy', 'policy', 'on_request', false, 'How personal data is handled in client engagements.'],
            ['fixture-business-continuity-plan', 'Business continuity summary', 'assurance', 'on_request', true, 'Summary of continuity and recovery arrangements.'],
            ['fixture-internal-pricing-model', 'Internal pricing model', 'corporate', 'internal', false, 'Internal only. Never listed.'],
        ];
        foreach ($specs as $i => [$slug, $title, $category, $visibility, $verify, $description]) {
            $doc = new ProcurementDocument;
            $doc->forceFill(['title' => self::PREFIX.$title, 'slug' => $slug, 'description' => $description, 'category' => $category,
                'visibility' => $visibility, 'requires_email_verification' => $verify, 'owner_id' => $actor->id, 'display_order' => $i, 'is_fixture' => true])->save();
            $pdf = app(CapabilityStatements::class)->render([
                'title' => self::PREFIX.$title, 'audience' => null, 'positioning' => null, 'methodology' => $description, 'security_quality' => null,
                'company' => ['brand_name' => 'Whizzonby', 'description' => 'Development fixture document. Not a real policy.'],
                'contact' => [], 'services' => [], 'industries' => [], 'projects' => [], 'technologies' => [], 'credentials' => [], 'version' => '1.0',
            ], now()->format('j F Y'), 'DEVELOPMENT FIXTURE');
            // A readable filename: the stored original name is the file's basename.
            $dir = sys_get_temp_dir().DIRECTORY_SEPARATOR.'procurement-fixture-'.bin2hex(random_bytes(4));
            mkdir($dir);
            $path = $dir.DIRECTORY_SEPARATOR.$slug.'.pdf';
            file_put_contents($path, $pdf);
            $v = app(DocumentStorage::class)->storeUpload($doc, $path, ['version_label' => '1.0', 'issue_date' => today()->subMonth(),
                'review_date' => today()->addMonths(5), 'change_summary' => 'Development fixture'], $actor);
            $workflow->recordSecurityReview($v, $actor, true, 'Development fixture generated locally by the platform.');
            $workflow->submit($v, $actor);
            $workflow->approve($v, $actor);
            $workflow->publish($v, $actor);
            $ledger['documents'][] = $doc->id;
        }
    }

    /** @param array<string,mixed> $ledger */
    private function supplierRecords(array &$ledger): void
    {
        $r = new SupplierRegistration;
        $r->fill(['platform_name' => self::PREFIX.'Example supplier register', 'jurisdiction' => 'England, Wales and Northern Ireland',
            'registration_type' => 'Supplier registration', 'supplier_identifier' => 'FIXTURE-0001', 'status' => 'registered',
            'registration_date' => today()->subMonths(2), 'renewal_date' => today()->addMonths(10), 'official_url' => 'https://example.test/register',
            'evidence_path' => 'fixtures/registration.pdf', 'evidence_filename' => 'registration.pdf']);
        $r->forceFill(['is_fixture' => true])->save();
        $r->forceFill(['verification_status' => VerificationStatus::Verified, 'is_public' => true, 'show_identifier' => true])->save();
        $ledger['registrations'][] = $r->id;

        $planned = new SupplierRegistration;
        $planned->fill(['platform_name' => self::PREFIX.'International supplier portal', 'status' => 'in_preparation', 'jurisdiction' => 'International']);
        $planned->forceFill(['is_fixture' => true])->save();
        $ledger['registrations'][] = $planned->id;

        $c = new SupplierCredential;
        $c->fill(['name' => self::PREFIX.'Example security certification', 'issuer' => self::PREFIX.'Example certification body', 'credential_type' => 'certification',
            'scope' => 'Development fixture scope', 'issue_date' => today()->subMonths(3), 'expiry_date' => today()->addDays(40),
            'verification_url' => 'https://example.test/verify/0001']);
        $c->forceFill(['is_fixture' => true])->save();
        $c->forceFill(['verification_status' => VerificationStatus::Verified, 'is_public' => true])->save();
        $ledger['credentials'][] = $c->id;

        $ind = new SupplierCredential;
        $ind->fill(['name' => self::PREFIX.'Cloud architect qualification', 'issuer' => self::PREFIX.'Example vendor', 'credential_type' => 'individual_qualification',
            'holder_type' => 'individual', 'holder_name' => self::PREFIX.'Engineer', 'expiry_date' => today()->addYear()]);
        $ind->forceFill(['is_fixture' => true])->save();
        $ledger['credentials'][] = $ind->id;

        $p = new InsurancePolicy;
        $p->fill(['insurance_type' => 'professional_indemnity', 'provider' => self::PREFIX.'Example insurer', 'policy_reference' => 'FIXTURE-POLICY-1',
            'coverage_amount' => 1000000, 'currency' => 'GBP', 'territorial_scope' => 'Worldwide excluding USA and Canada (fixture)',
            'start_date' => today()->subMonths(6), 'expiry_date' => today()->addMonths(6), 'evidence_path' => 'fixtures/schedule.pdf', 'evidence_filename' => 'schedule.pdf']);
        $p->forceFill(['is_fixture' => true])->save();
        $p->forceFill(['verification_status' => VerificationStatus::Verified, 'disclosure_approved' => true, 'disclose_amount' => true])->save();
        $ledger['insurance'][] = $p->id;
    }

    /** Publishes the seeded draft statements temporarily; --remove returns them to draft. @param array<string,mixed> $ledger */
    private function compliance(array &$ledger): void
    {
        foreach (ComplianceTopic::query()->where('status', ComplianceStatus::Draft)->get() as $t) {
            $t->forceFill(['status' => ComplianceStatus::Published, 'approved_at' => now(), 'approved_by' => auth()->id(),
                'approved_fingerprint' => $t->fingerprint(), 'published_at' => now()])->save();
            $ledger['compliance'][] = $t->id;
        }
    }

    /** @param array<string,mixed> $ledger */
    private function statement(User $actor, array &$ledger): void
    {
        $template = CapabilityStatementTemplate::query()->where('key', 'corporate')->firstOrFail();
        $s = new CapabilityStatement;
        $s->fill(['capability_statement_template_id' => $template->id, 'title' => self::PREFIX.'Corporate Capability Statement', 'slug' => 'fixture-corporate-capability-statement',
            'intended_audience' => $template->audience, 'positioning' => $template->focus,
            'methodology' => "We start with a short discovery to agree outcomes, constraints and risks, then deliver in small, tested increments with regular demonstrations.\n\nEach release is reviewed, documented and handed over with the information needed to run it.",
            'security_quality' => 'Security and quality are built into delivery: code review, automated testing, dependency checks and least-privilege access for every environment.',
            'contact_setting' => 'procurement_email', 'library_visibility' => 'public']);
        $s->forceFill(['is_fixture' => true])->save();
        $s->services()->sync(Service::query()->published()->orderBy('display_order')->pluck('id'));
        $s->credentials()->sync(SupplierCredential::query()->where('is_fixture', true)->where('holder_type', 'company')->pluck('id'));
        $svc = app(CapabilityStatements::class);
        $svc->submit($s, $actor);
        $svc->approve($s, $actor);
        $svc->publish($s, $actor);
        $ledger['statements'][] = $s->id;
        $ledger['documents'][] = $s->refresh()->procurement_document_id;
    }

    /** @param array<string,mixed> $ledger */
    private function opportunities(User $actor, array &$ledger): void
    {
        $wf = app(OpportunityWorkflow::class);
        $specs = [
            ['Case management system replacement', 'Example Borough Council', 'GB', 'Europe/London', 18, 'high', [OpportunityStatus::UnderReview, OpportunityStatus::Qualification, OpportunityStatus::GoNoGo]],
            ['Programme monitoring platform', 'Example Development Agency', 'KE', 'Africa/Nairobi', 35, 'medium', [OpportunityStatus::UnderReview]],
            ['Cloud hosting framework lot', 'Example Central Buying Body', 'GB', 'Europe/London', 6, 'medium', []],
        ];
        foreach ($specs as [$title, $buyer, $country, $tz, $days, $priority, $moves]) {
            $o = new Opportunity;
            $o->fill(['title' => self::PREFIX.$title, 'procuring_organisation' => self::PREFIX.$buyer, 'country' => $country, 'jurisdiction' => $country === 'GB' ? 'England' : 'Kenya',
                'portal' => self::PREFIX.'Example portal', 'official_url' => 'https://example.test/notice/'.strtolower(str_replace(' ', '-', $title)),
                'tender_reference' => 'FX-'.random_int(1000, 9999), 'procedure_type' => 'Open procedure', 'deadline_timezone' => $tz,
                'description' => 'Development fixture opportunity. Not a real tender.', 'priority' => $priority, 'responsible_user_id' => $actor->id,
                'publication_date' => today()->subDays(10),
                'clarification_deadline' => Carbon::parse(today()->addDays(max(2, $days - 7))->format('Y-m-d').' 12:00', $tz),
                'submission_deadline' => Carbon::parse(today()->addDays($days)->format('Y-m-d').' 12:00', $tz)]);
            $o->forceFill(['is_fixture' => true])->save();
            foreach ($moves as $to) {
                $wf->move($o, $actor, $to, 'Fixture progression');
            }
            foreach ([[QualificationArea::TechnicalCapability, true, CheckOutcome::Met], [QualificationArea::Certifications, true, CheckOutcome::Unknown],
                [QualificationArea::Insurance, true, CheckOutcome::Met], [QualificationArea::Experience, false, CheckOutcome::NotMet],
                [QualificationArea::Deadline, false, CheckOutcome::Met]] as $k => [$area, $mandatory, $outcome]) {
                $o->qualificationChecks()->create(['area' => $area, 'question' => self::PREFIX.$area->label(), 'is_mandatory' => $mandatory, 'outcome' => $outcome, 'sort_order' => $k]);
            }
            $o->requirements()->create(['title' => self::PREFIX.'Method statement: delivery approach', 'category' => 'technical', 'is_mandatory' => true,
                'source_document' => 'Invitation to Tender', 'source_reference' => 'Section 4.2', 'status' => 'in_progress',
                'responsible_user_id' => $actor->id, 'due_at' => Carbon::parse(today()->addDays(max(1, $days - 3))->format('Y-m-d').' 17:00', $tz)]);
            $o->deadlines()->create(['kind' => 'internal_review', 'title' => self::PREFIX.'Internal bid review', 'due_at' => Carbon::parse(today()->addDays(max(1, $days - 2))->format('Y-m-d').' 10:00', $tz),
                'timezone' => $tz, 'is_managed' => false]);
            $ledger['opportunities'][] = $o->id;
        }
    }

    /** @param array<string,mixed> $ledger */
    private function requests(User $actor, array &$ledger): void
    {
        $svc = app(DocumentRequestService::class);
        $doc = ProcurementDocument::query()->where('slug', 'fixture-data-protection-policy')->firstOrFail();
        foreach ([['Ada Fixture', 'ada.fixture@example.test', 'Example Borough Council'], ['Kwame Fixture', 'kwame.fixture@example.test', 'Example Development Agency']] as $i => [$name, $email, $org]) {
            $r = $svc->submit($doc, ['full_name' => self::PREFIX.$name, 'email' => $email, 'organisation' => self::PREFIX.$org, 'job_title' => 'Procurement officer',
                'country' => 'GB', 'procurement_reference' => 'FX-REQ-'.($i + 1), 'purpose' => self::PREFIX.'Supplier due diligence for a technology procurement.'], 'fixture')['request'];
            if ($i === 0) {
                $svc->approve($r, $actor, 'Fixture approval', 14, 5);
            }
            $ledger['requests'][] = $r->id;
        }

        $result = app(EnquiryService::class)->submit([
            'full_name' => self::PREFIX.'Grace Buyer', 'email' => 'grace.fixture@example.test', 'organisation' => self::PREFIX.'Example University', 'country' => 'GB',
            'category' => 'procurement', 'description' => self::PREFIX.'We are planning a student services platform tender and would like to understand your approach.',
            'source' => 'procurement_enquiry',
        ], 'fixture', null, function ($e) {
            $d = new EnquiryProcurementDetail;
            $d->forceFill(['enquiry_id' => $e->id, 'organisation_type' => 'education', 'requirement_type' => 'pre_market_engagement',
                'service_slugs' => ['software-engineering', 'cloud-devops'], 'opportunity_title' => self::PREFIX.'Student services platform',
                'procurement_stage' => 'market_engagement', 'engagement_model' => 'discovery'])->save();
        });
        $ledger['enquiries'][] = $result['enquiry']->id;
    }

    private function remove(): void
    {
        if (! Storage::disk('local')->exists(self::LEDGER)) {
            $this->info('No procurement fixtures to remove.');

            return;
        }
        $ledger = json_decode((string) Storage::disk('local')->get(self::LEDGER), true);
        $actor = User::role(Role::SuperAdministrator->value)->orderBy('id')->firstOrFail();
        auth()->setUser($actor);

        DB::transaction(function () use ($ledger) {
            DB::table('procurement_document_requests')->whereIn('id', $ledger['requests'] ?? [])->delete();
            DB::table('enquiries')->whereIn('id', $ledger['enquiries'] ?? [])->delete();
            foreach ($ledger['opportunities'] ?? [] as $id) {
                DB::table('procurement_deadlines')->where('deadlineable_type', (new Opportunity)->getMorphClass())->where('deadlineable_id', $id)->delete();
                $reqIds = DB::table('procurement_opportunity_requirements')->where('procurement_opportunity_id', $id)->pluck('id');
                DB::table('procurement_deadlines')->where('deadlineable_type', (new OpportunityRequirement)->getMorphClass())->whereIn('deadlineable_id', $reqIds)->delete();
            }
            DB::table('procurement_opportunities')->whereIn('id', $ledger['opportunities'] ?? [])->delete();

            foreach ($ledger['statements'] ?? [] as $id) {
                DB::table('capability_statement_versions')->where('capability_statement_id', $id)->delete();
            }
            DB::table('capability_statements')->whereIn('id', $ledger['statements'] ?? [])->delete();

            $docIds = array_filter($ledger['documents'] ?? []);
            $versions = DB::table('procurement_document_versions')->whereIn('procurement_document_id', $docIds)->get(['id', 'disk', 'path']);
            $versionIds = $versions->pluck('id');
            DB::table('procurement_document_downloads')->whereIn('procurement_document_version_id', $versionIds)->delete();
            DB::table('procurement_access_grants')->whereIn('procurement_document_version_id', $versionIds)->delete();
            DB::table('procurement_document_requests')->whereIn('procurement_document_id', $docIds)->delete();
            DB::table('procurement_document_approvals')->whereIn('procurement_document_version_id', $versionIds)->delete();
            DB::table('procurement_deadlines')->where('deadlineable_type', (new DocumentVersion)->getMorphClass())->whereIn('deadlineable_id', $versionIds)->delete();
            DB::table('procurement_document_versions')->whereIn('id', $versionIds)->delete();
            DB::table('procurement_documents')->whereIn('id', $docIds)->delete();
            foreach ($versions as $v) {
                Storage::disk($v->disk)->delete($v->path);
            }

            foreach (['registrations' => [SupplierRegistration::class, 'supplier_registrations'], 'credentials' => [SupplierCredential::class, 'supplier_credentials'],
                'insurance' => [InsurancePolicy::class, 'insurance_policies']] as $key => [$model, $table]) {
                DB::table('procurement_deadlines')->where('deadlineable_type', (new $model)->getMorphClass())->whereIn('deadlineable_id', $ledger[$key] ?? [])->delete();
                DB::table('capability_statement_supplier_credential')->when($key === 'credentials', fn ($q) => $q->whereIn('supplier_credential_id', $ledger[$key] ?? []), fn ($q) => $q->whereRaw('1 = 0'))->delete();
                DB::table($table)->whereIn('id', $ledger[$key] ?? [])->delete();
            }

            foreach (ComplianceTopic::query()->whereIn('id', $ledger['compliance'] ?? [])->get() as $t) {
                $t->forceFill(['status' => ComplianceStatus::Draft, 'approved_at' => null, 'approved_by' => null, 'approved_fingerprint' => null, 'published_at' => null])->save();
            }

            foreach ($ledger['settings'] ?? [] as $entry) {
                $s = SiteSetting::query()->where(['group' => $entry['group'], 'key' => $entry['key']])->first();
                // Only undo our own value: a fact someone has since changed (for example the real
                // company details entered in the admin) is left exactly as it is (Sprint 6 fix).
                if ($s === null || ! SiteSetting::stillFixtureValue($s, $entry)) {
                    continue;
                }
                if ($entry['previous'] === null) {
                    $s->delete();
                } else {
                    $s->forceFill(['value' => $entry['previous']['value'], 'is_public' => $entry['previous']['is_public'], 'is_verified' => $entry['previous']['is_verified']])->saveQuietly();
                }
            }
        });

        Storage::disk('local')->delete(self::LEDGER);
        PublicProcurement::bump();
        PublicSettings::forget();
        $this->info('Procurement fixtures removed.');
    }
}

<?php

namespace App\Modules\BusinessDevelopment\Console;

use App\Modules\BusinessDevelopment\EnquiryConversion;
use App\Modules\BusinessDevelopment\Enums\LeadStatus;
use App\Modules\BusinessDevelopment\Enums\PartnershipStatus;
use App\Modules\BusinessDevelopment\Enums\PipelineStage;
use App\Modules\BusinessDevelopment\LeadWorkflow;
use App\Modules\BusinessDevelopment\Models\Activity;
use App\Modules\BusinessDevelopment\Models\CommercialOpportunity;
use App\Modules\BusinessDevelopment\Models\Contact;
use App\Modules\BusinessDevelopment\Models\CrmTask;
use App\Modules\BusinessDevelopment\Models\Lead;
use App\Modules\BusinessDevelopment\Models\Organisation;
use App\Modules\BusinessDevelopment\Models\Partnership;
use App\Modules\BusinessDevelopment\PartnershipWorkflow;
use App\Modules\BusinessDevelopment\PipelineWorkflow;
use App\Modules\BusinessDevelopment\ProcurementLink;
use App\Modules\BusinessDevelopment\TaskService;
use App\Modules\Commercial\ContractWorkflow;
use App\Modules\Commercial\Models\CommercialDocumentVersion;
use App\Modules\Commercial\Models\Contract;
use App\Modules\Commercial\Models\ContractMilestone;
use App\Modules\Commercial\Models\Proposal;
use App\Modules\Commercial\Models\Quotation;
use App\Modules\Commercial\ProposalWorkflow;
use App\Modules\Commercial\QuotationWorkflow;
use App\Modules\Enquiries\EnquiryService;
use App\Modules\Enquiries\Models\Enquiry;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Role;
use App\Modules\Procurement\Enums\OpportunityStatus;
use App\Modules\Procurement\Models\Opportunity as Tender;
use App\Modules\Procurement\OpportunityWorkflow;
use App\Modules\Settings\Models\SiteSetting;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Development fixtures for the CRM and commercial modules (Sprint 5 §45). Never in production.
 *
 *   php artisan crm:fixtures               The ten §45 scenarios, run through the real workflows.
 *   php artisan crm:fixtures --volume=500  Also N extra organisations, opportunities, activities
 *                                          and tasks, for admin performance measurement (§41).
 *   php artisan crm:fixtures --remove      Removes everything it created (including generated PDFs,
 *                                          deadlines and notifications) and restores any company
 *                                          setting it touched.
 *
 * Every name is prefixed "[DEV FIXTURE]", uses the reserved example.test domain, and the rows carry
 * is_fixture. No real organisation is used as a fictional customer. No email leaves the platform:
 * communications stay drafts and enquiry acknowledgements are switched off for the run.
 */
class CrmFixtures extends Command
{
    protected $signature = 'crm:fixtures {--remove} {--volume=0 : Extra records for performance measurement}';

    protected $description = 'Create or remove clearly labelled CRM and commercial development fixtures (not available in production)';

    public const PREFIX = '[DEV FIXTURE] ';

    private const LEDGER = 'crm-fixtures.json';

    /** @var array<string, list<int>|list<array<string,mixed>>|string> */
    private array $ledger = [];

    public function handle(): int
    {
        if (app()->isProduction()) {
            $this->error('CRM fixtures are never created in production.');

            return self::FAILURE;
        }
        if ($this->option('remove')) {
            $this->remove();

            return self::SUCCESS;
        }
        if (Storage::disk('local')->exists(self::LEDGER)) {
            $this->warn('CRM fixtures already exist. Run with --remove first.');

            return self::FAILURE;
        }

        $actor = User::role(Role::SuperAdministrator->value)->orderBy('id')->firstOrFail();
        auth()->setUser($actor);
        config(['whizzonby.enquiries.send_acknowledgement' => false]);
        $this->ledger = ['started_at' => now()->toIso8601String(), 'settings' => [], 'enquiries' => [], 'organisations' => [], 'contacts' => [],
            'leads' => [], 'opportunities' => [], 'tenders' => [], 'partnerships' => [], 'proposals' => [], 'quotations' => [], 'contracts' => [],
            'activities' => [], 'tasks' => []];

        DB::transaction(function () use ($actor) {
            $this->settings();
            $this->scenarios($actor);
            $this->volume($actor, max(0, (int) $this->option('volume')));
        });

        Storage::disk('local')->put(self::LEDGER, (string) json_encode($this->ledger, JSON_PRETTY_PRINT));
        $this->info('CRM fixtures created. Remove them with: php artisan crm:fixtures --remove');

        return self::SUCCESS;
    }

    /** Company facts the PDFs need, only where no real published value exists. */
    private function settings(): void
    {
        foreach ([['legal', 'legal_name', self::PREFIX.'Whizzonby Example Ltd'], ['legal', 'company_number', '00000000'],
            ['company', 'website', 'https://example.test'], ['contact', 'general_email', 'hello@example.test'], ['branding', 'brand_name', 'Whizzonby']] as [$g, $k, $v]) {
            $s = SiteSetting::query()->firstOrNew(['group' => $g, 'key' => $k]);
            if ($s->exists && $s->isPublished()) {
                continue;
            }
            $this->ledger['settings'][] = ['group' => $g, 'key' => $k, 'previous' => $s->exists ? $s->only(['value', 'is_public', 'is_verified']) : null, 'fixture' => $v];
            $s->value = $v;
            $s->save();
            $s->forceFill(['is_verified' => true, 'is_public' => true])->save();
        }
    }

    private function scenarios(User $actor): void
    {
        $pipeline = app(PipelineWorkflow::class);
        $tasks = app(TaskService::class);

        // 1. New website enquiry (left unconverted for review).
        $this->enquiry('Northfield Example Housing', 'Jo Example', 'jo@northfield.example.test', 'software-engineering',
            self::PREFIX.'We need a tenant repairs portal to replace spreadsheets and email.');

        // 2. Qualified software development lead (from a second enquiry, converted with the real conversion flow).
        $e2 = $this->enquiry('Riverside Example Trust', 'Sam Example', 'sam@riverside.example.test', 'software-engineering',
            self::PREFIX.'Looking for help building a grant management system for our programmes.');
        $converted = app(EnquiryConversion::class)->convert($e2, $actor, ['organisation_mode' => 'new', 'organisation_name' => self::PREFIX.'Riverside Example Trust',
            'organisation_type' => 'ngo', 'contact_mode' => 'new', 'create' => 'lead', 'assigned_to' => $actor->id]);
        $lead = $converted['lead'];
        $this->track($converted);
        foreach ([LeadStatus::Contacted, LeadStatus::Qualifying, LeadStatus::Qualified] as $s) {
            app(LeadWorkflow::class)->move($lead, $actor, $s, $s === LeadStatus::Qualified ? self::PREFIX.'Budget holder confirmed; requirements understood.' : null);
        }

        // 3. Cloud infrastructure opportunity in discovery, with a discovery activity and a follow-up.
        $cloudOrg = $this->organisation('Hillcrest Example Council', 'local_authority');
        $cloudContact = $this->contact($cloudOrg, 'Alex', 'Example', 'alex@hillcrest.example.test', 'Head of IT');
        $cloud = $pipeline->create($actor, ['title' => self::PREFIX.'Cloud migration of case management', 'organisation_id' => $cloudOrg->id, 'contact_id' => $cloudContact->id,
            'opportunity_type' => 'cloud_infrastructure', 'estimated_value' => '85000.00', 'currency' => 'GBP', 'probability' => 30,
            'expected_close_on' => today()->addMonths(3), 'assigned_to' => $actor->id, 'next_action' => 'Share discovery notes', 'next_action_on' => today()->addDays(5)]);
        $this->fixture($cloud, 'opportunities');
        $pipeline->move($cloud, $actor, PipelineStage::Discovery);
        $this->activity($actor, $cloud, 'discovery', self::PREFIX.'Discovery workshop', 'Current hosting and constraints mapped.');
        $this->fixture($tasks->create($actor, ['title' => self::PREFIX.'Send discovery summary', 'assigned_to' => $actor->id,
            'due_at' => now('Europe/London')->addDays(2)->setTime(10, 0), 'due_timezone' => 'Europe/London'], $cloud), 'tasks');

        // 4. Procurement opportunity: tender qualified, go decision, linked to the pipeline, submission recorded.
        $buyer = $this->organisation('Eastgate Example Health Board', 'healthcare');
        $tender = new Tender;
        $tender->fill(['title' => self::PREFIX.'Patient booking platform', 'procuring_organisation' => self::PREFIX.'Eastgate Example Health Board',
            'deadline_timezone' => 'Europe/London', 'organisation_id' => $buyer->id, 'responsible_user_id' => $actor->id]);
        $tender->forceFill(['is_fixture' => true])->save();
        $this->ledger['tenders'][] = $tender->id;
        $tw = app(OpportunityWorkflow::class);
        foreach ([OpportunityStatus::UnderReview, OpportunityStatus::Qualification, OpportunityStatus::GoNoGo] as $s) {
            $tw->move($tender->refresh(), $actor, $s);
        }
        $tw->decide($tender->refresh(), $actor, true, self::PREFIX.'Strong fit; capacity confirmed.', acknowledgeUnresolved: true);
        $linked = app(ProcurementLink::class)->link($tender->refresh(), $actor);
        $this->fixture($linked, 'opportunities');
        $pipeline->move($linked->refresh(), $actor, PipelineStage::ProposalPreparation);
        // A tender response waiting for review (shows the approval step).
        app(ProposalWorkflow::class)->submitForReview($this->proposal($linked, 'procurement_response', 'Patient booking platform tender response'), $actor);

        // 5. Partnership discussion.
        $partnerOrg = $this->organisation('Lakeside Example Systems', 'technology_company');
        $p = new Partnership;
        $p->fill(['organisation_id' => $partnerOrg->id, 'partnership_type' => 'delivery_partner', 'owner_id' => $actor->id,
            'collaboration_areas' => self::PREFIX.'Joint delivery of data platform work', 'review_on' => today()->addMonths(2)]);
        $p->forceFill(['is_fixture' => true])->save();
        $this->ledger['partnerships'][] = $p->id;
        app(PartnershipWorkflow::class)->move($p, $actor, PartnershipStatus::UnderDiscussion);

        // 6. Draft proposal (on the cloud opportunity).
        $this->proposal($cloud, 'cloud_devops', 'Cloud migration proposal');

        // 7–9. Approved proposal, approved and issued quotation, executed contract, closed-won opportunity.
        $wonOrg = $this->organisation('Meadow Example Foundation', 'ngo');
        $won = $pipeline->create($actor, ['title' => self::PREFIX.'Volunteer management system', 'organisation_id' => $wonOrg->id,
            'opportunity_type' => 'software_development', 'estimated_value' => '42000.00', 'currency' => 'GBP', 'probability' => 70, 'assigned_to' => $actor->id]);
        $this->fixture($won, 'opportunities');
        $pipeline->move($won, $actor, PipelineStage::ProposalPreparation);
        $proposal = $this->proposal($won, 'software_development', 'Volunteer management system proposal');
        $pw = app(ProposalWorkflow::class);
        $pw->submitForReview($proposal, $actor);
        $pw->approve($proposal->refresh(), $actor, self::PREFIX.'Reviewed');

        $q = new Quotation;
        $q->fill(['title' => self::PREFIX.'Volunteer management system build', 'organisation_id' => $wonOrg->id, 'commercial_opportunity_id' => $won->id,
            'proposal_id' => $proposal->id, 'currency' => 'GBP', 'pricing_model' => 'fixed', 'issue_on' => today(), 'validity_on' => today()->addDays(30),
            'payment_terms' => self::PREFIX.'30% on start, 40% at beta, 30% on acceptance.']);
        $q->forceFill(['is_fixture' => true])->save();
        $this->ledger['quotations'][] = $q->id;
        $qw = app(QuotationWorkflow::class);
        $qw->saveLines($q, $actor, [
            ['description' => 'Discovery and design', 'unit' => 'fixed', 'quantity' => '1', 'unit_price' => '6000.00'],
            ['description' => 'Build and test', 'unit' => 'fixed', 'quantity' => '1', 'unit_price' => '28000.00'],
            ['description' => 'Launch support', 'unit' => 'day', 'quantity' => '5', 'unit_price' => '650.00', 'discount_percent' => '10'],
        ]);
        $qw->submitForReview($q->refresh(), $actor);
        $qw->approve($q->refresh(), $actor);
        $qw->issue($q->refresh(), $actor);

        $pw->recordSubmission($proposal->refresh(), $actor, self::PREFIX.'Sent v1 PDF to the client (fixture record).');
        $pipeline->move($won->refresh(), $actor, PipelineStage::Negotiation);
        $pw->startNegotiation($proposal->refresh(), $actor);
        $pw->recordAcceptance($proposal->refresh(), $actor, self::PREFIX.'Written acceptance received (fixture record).');

        $c = new Contract;
        $c->fill(['title' => self::PREFIX.'Volunteer management system agreement', 'organisation_id' => $wonOrg->id, 'commercial_opportunity_id' => $won->id,
            'proposal_id' => $proposal->id, 'quotation_id' => $q->id, 'contract_type' => 'fixed_price', 'agreed_value' => (string) $q->refresh()->total,
            'currency' => 'GBP', 'start_on' => today()->addDays(7), 'end_on' => today()->addMonths(6), 'notice_period_days' => 30, 'responsible_id' => $actor->id]);
        $c->forceFill(['is_fixture' => true])->save();
        $this->ledger['contracts'][] = $c->id;
        app(ContractWorkflow::class)->confirmExecution($c, $actor, self::PREFIX.'Signed by both parties (fixture record; nothing was signed).');
        $pipeline->move($won->refresh(), $actor, PipelineStage::ClosedWon, null, self::PREFIX.'Executed contract recorded.');

        // 10. Overdue follow-up.
        $this->fixture($tasks->create($actor, ['title' => self::PREFIX.'Chase reply on repairs portal enquiry', 'assigned_to' => $actor->id,
            'due_at' => now('Europe/London')->subDays(3)->setTime(9, 0), 'due_timezone' => 'Europe/London', 'priority' => 'high'], $cloud), 'tasks');
    }

    /** Extra labelled rows for admin performance measurement. */
    private function volume(User $actor, int $n): void
    {
        if ($n === 0) {
            return;
        }
        $stages = PipelineStage::open();
        for ($i = 1; $i <= $n; $i++) {
            $org = $this->organisation(sprintf('Volume Example Organisation %04d', $i), 'commercial_business');
            $o = app(PipelineWorkflow::class)->create($actor, ['title' => self::PREFIX.sprintf('Volume opportunity %04d', $i), 'organisation_id' => $org->id,
                'opportunity_type' => 'software_development', 'estimated_value' => (string) (5000 + ($i % 40) * 1000).'.00', 'currency' => $i % 5 === 0 ? 'USD' : 'GBP',
                'probability' => $i % 3 === 0 ? null : 20 + $i % 60, 'expected_close_on' => today()->addDays($i % 180), 'assigned_to' => $actor->id]);
            $this->fixture($o, 'opportunities');
            $stage = $stages[$i % count($stages)];
            if ($stage !== PipelineStage::New) {
                app(PipelineWorkflow::class)->move($o, $actor, $stage);
            }
            $this->activity($actor, $o, 'call', self::PREFIX.sprintf('Volume call %04d', $i), null);
            foreach ([-2, 4] as $offset) {
                $this->fixture(app(TaskService::class)->create($actor, ['title' => self::PREFIX.sprintf('Volume follow-up %04d', $i), 'assigned_to' => $actor->id,
                    'due_at' => now()->addDays($offset + $i % 20), 'due_timezone' => 'Europe/London'], $o), 'tasks');
            }
        }
        $this->info("Created {$n} extra organisations and opportunities, {$n} activities and ".(2 * $n).' tasks.');
    }

    private function enquiry(string $org, string $name, string $email, string $category, string $description): Enquiry
    {
        $e = app(EnquiryService::class)->submit(['full_name' => self::PREFIX.$name, 'organisation' => self::PREFIX.$org, 'email' => $email,
            'country' => 'GB', 'category' => $category, 'description' => $description, 'source' => 'dev_fixture'], 'fixture')['enquiry'];
        $this->ledger['enquiries'][] = $e->id;

        return $e;
    }

    private function organisation(string $name, string $type): Organisation
    {
        $o = new Organisation;
        $o->fill(['name' => self::PREFIX.$name, 'organisation_type' => $type, 'relationship_status' => 'prospect', 'country' => 'GB',
            'website' => 'https://'.strtolower((string) preg_replace('/[^a-z0-9]+/i', '-', $name)).'.example.test']);
        $o->forceFill(['is_fixture' => true])->save();
        $this->ledger['organisations'][] = $o->id;

        return $o;
    }

    private function contact(Organisation $org, string $first, string $last, string $email, string $title): Contact
    {
        $c = new Contact;
        $c->fill(['organisation_id' => $org->id, 'first_name' => $first, 'last_name' => $last.' [DEV FIXTURE]', 'email' => $email, 'job_title' => $title,
            'source' => 'direct_introduction', 'purpose' => self::PREFIX.'Discussing a potential engagement']);
        $c->forceFill(['is_fixture' => true])->save();
        $this->ledger['contacts'][] = $c->id;

        return $c;
    }

    private function activity(User $actor, CommercialOpportunity $o, string $type, string $subject, ?string $outcome): void
    {
        $a = new Activity;
        $a->fill(['subject' => $subject, 'type' => $type, 'occurred_at' => now()->subDay(), 'user_id' => $actor->id,
            'organisation_id' => $o->organisation_id, 'commercial_opportunity_id' => $o->id, 'outcome' => $outcome]);
        $a->forceFill(['is_fixture' => true])->save();
        $this->ledger['activities'][] = $a->id;
    }

    private function proposal(CommercialOpportunity $o, string $type, string $title): Proposal
    {
        $p = new Proposal;
        $p->fill(['title' => self::PREFIX.$title, 'organisation_id' => $o->organisation_id, 'commercial_opportunity_id' => $o->id, 'proposal_type' => $type,
            'currency' => 'GBP', 'validity_on' => today()->addDays(30), 'responsible_id' => auth()->id(),
            'executive_summary' => self::PREFIX.'Sample content for visual and functional testing. Not a real offer.',
            'client_requirements' => 'Replace manual processes with a secure, maintainable system.',
            'proposed_solution' => 'A web application with role-based access, audit history and automated tests.',
            'scope_of_work' => 'Discovery, design, build, testing, deployment and handover.',
            'deliverables' => ['Discovery report', 'Production system', 'Handover documentation'],
            'milestones' => [['title' => 'Discovery', 'timing' => 'Weeks 1–2'], ['title' => 'Beta', 'timing' => 'Week 8'], ['title' => 'Launch', 'timing' => 'Week 12']],
            'assumptions' => 'Client provides timely access to stakeholders and data.', 'exclusions' => 'Hosting costs are paid directly by the client.',
            'next_steps' => 'Confirm scope and agree a start date.']);
        $p->forceFill(['is_fixture' => true])->save();
        $this->ledger['proposals'][] = $p->id;

        return $p;
    }

    /** @param array{lead:?Lead,opportunity:?CommercialOpportunity,organisation:?Organisation,contact:?Contact} $r */
    private function track(array $r): void
    {
        foreach (['lead' => 'leads', 'opportunity' => 'opportunities', 'organisation' => 'organisations', 'contact' => 'contacts'] as $k => $bucket) {
            if ($r[$k] !== null) {
                $this->fixture($r[$k], $bucket);
            }
        }
    }

    private function fixture(Lead|CommercialOpportunity|Organisation|Contact|CrmTask $m, string $bucket): void
    {
        $m->forceFill(['is_fixture' => true])->saveQuietly();
        $this->ledger[$bucket][] = $m->id;
    }

    private function remove(): void
    {
        if (! Storage::disk('local')->exists(self::LEDGER)) {
            $this->info('No CRM fixtures to remove.');

            return;
        }
        /** @var array<string, mixed> $l */
        $l = json_decode((string) Storage::disk('local')->get(self::LEDGER), true);
        $ids = fn (string $k) => array_values(array_unique(array_map('intval', $l[$k] ?? [])));
        $files = [];

        DB::transaction(function () use ($l, $ids, &$files) {
            $opps = $ids('opportunities');
            $proposals = DB::table('proposals')->whereIn('id', $ids('proposals'))->orWhereIn('commercial_opportunity_id', $opps)->pluck('id')->all();
            $quotations = DB::table('quotations')->whereIn('id', $ids('quotations'))->orWhereIn('commercial_opportunity_id', $opps)->pluck('id')->all();
            $contracts = DB::table('contracts')->whereIn('id', $ids('contracts'))->orWhereIn('commercial_opportunity_id', $opps)->pluck('id')->all();
            $documents = DB::table('commercial_documents')->whereIn('proposal_id', $proposals)->orWhereIn('quotation_id', $quotations)
                ->orWhereIn('contract_id', $contracts)->orWhereIn('commercial_opportunity_id', $opps)->pluck('id')->all();
            $versions = DB::table('commercial_document_versions')->whereIn('commercial_document_id', $documents)->get(['id', 'path']);
            $files = $versions->pluck('path')->all();

            $morph = fn (string $class) => (new $class)->getMorphClass();
            $milestones = DB::table('contract_milestones')->whereIn('contract_id', $contracts)->pluck('id')->all();
            $tasks = DB::table('crm_tasks')->whereIn('id', $ids('tasks'))
                ->orWhere(fn ($q) => $q->where('taskable_type', $morph(CommercialOpportunity::class))->whereIn('taskable_id', $opps))->pluck('id')->all();
            foreach ([[CrmTask::class, $tasks], [Contract::class, $contracts], [Proposal::class, $proposals], [Partnership::class, $ids('partnerships')],
                [ContractMilestone::class, $milestones], [Tender::class, $ids('tenders')]] as [$class, $list]) {
                DB::table('procurement_deadlines')->where('deadlineable_type', $morph($class))->whereIn('deadlineable_id', $list)->delete();
            }
            DB::table('notifications')->where('created_at', '>=', Carbon::parse((string) $l['started_at']))->delete();

            $comms = DB::table('communications')->whereIn('commercial_opportunity_id', $opps)->orWhereIn('organisation_id', $ids('organisations'))->pluck('id');
            DB::table('communication_attachments')->whereIn('communication_id', $comms)->delete();
            DB::table('communications')->whereIn('id', $comms)->delete();
            DB::table('crm_tasks')->whereIn('id', $tasks)->delete();
            DB::table('activities')->whereIn('id', $ids('activities'))->orWhereIn('commercial_opportunity_id', $opps)->delete();
            DB::table('contracts')->whereIn('id', $contracts)->delete();
            DB::table('proposals')->whereIn('id', $proposals)->update(['quotation_id' => null]);
            DB::table('proposal_versions')->whereIn('proposal_id', $proposals)->delete();
            DB::table('quotation_versions')->whereIn('quotation_id', $quotations)->delete();
            DB::table('quotations')->whereIn('id', $quotations)->delete();
            DB::table('proposals')->whereIn('id', $proposals)->delete();
            DB::table('commercial_document_versions')->whereIn('id', $versions->pluck('id'))->delete();
            DB::table('commercial_documents')->whereIn('id', $documents)->delete();
            DB::table('partnerships')->whereIn('id', $ids('partnerships'))->delete();
            DB::table('leads')->whereIn('id', $ids('leads'))->update(['converted_opportunity_id' => null]);
            DB::table('commercial_opportunities')->whereIn('id', $opps)->delete();
            DB::table('leads')->whereIn('id', $ids('leads'))->delete();
            foreach ($ids('tenders') as $t) {
                DB::table('procurement_opportunity_status_history')->where('procurement_opportunity_id', $t)->delete();
            }
            DB::table('procurement_opportunities')->whereIn('id', $ids('tenders'))->delete();
            DB::table('contacts')->whereIn('id', $ids('contacts'))->delete();
            DB::table('organisations')->whereIn('id', $ids('organisations'))->delete();
            DB::table('enquiries')->whereIn('id', $ids('enquiries'))->delete();

            foreach ($l['settings'] ?? [] as $s) {
                $row = SiteSetting::query()->where(['group' => $s['group'], 'key' => $s['key']])->first();
                // Leave any value changed since the fixtures were created (Sprint 6 fix).
                if ($row === null || ! SiteSetting::stillFixtureValue($row, $s)) {
                    continue;
                }
                if ($s['previous'] === null) {
                    $row->delete();
                } else {
                    $row->forceFill($s['previous'])->save();
                }
            }
        });

        foreach ($files as $path) {
            Storage::disk(CommercialDocumentVersion::DISK)->delete($path);
        }
        Storage::disk('local')->delete(self::LEDGER);
        $this->info('CRM fixtures removed. Audit log entries about them are kept (the audit log is append-only).');
    }
}

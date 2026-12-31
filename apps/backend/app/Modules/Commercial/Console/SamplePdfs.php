<?php

namespace App\Modules\Commercial\Console;

use App\Modules\BusinessDevelopment\Models\Organisation;
use App\Modules\Commercial\CommercialPdf;
use App\Modules\Commercial\Models\Proposal;
use App\Modules\Commercial\Models\Quotation;
use App\Modules\Commercial\QuotationWorkflow;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Role;
use App\Modules\Settings\Models\SiteSetting;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use RuntimeException;

/**
 * Renders sample proposal and quotation PDFs for visual QA (Sprint 5 §46). Never in production.
 *
 * Builds labelled "[DEV FIXTURE]" records and company facts inside a transaction, renders them with
 * the real templates and calculator, writes the PDFs, then rolls everything back: nothing is stored.
 * Approved-style samples have no watermark (as an approved version would) but every name, the legal
 * name and the recipient are labelled as fixtures; draft samples carry the DRAFT watermark.
 */
class SamplePdfs extends Command
{
    protected $signature = 'commercial:sample-pdfs {--out= : Output directory}';

    protected $description = 'Render development sample proposals and quotations for visual review (not available in production)';

    private const P = '[DEV FIXTURE] ';

    public function handle(CommercialPdf $pdf): int
    {
        if (app()->isProduction()) {
            $this->error('Sample PDFs are never generated in production.');

            return self::FAILURE;
        }
        $out = rtrim((string) ($this->option('out') ?: storage_path('app/private/sample-commercial')), '/\\');
        File::ensureDirectoryExists($out);
        $actor = User::role(Role::SuperAdministrator->value)->orderBy('id')->firstOrFail();
        auth()->setUser($actor);

        $files = [];
        try {
            DB::transaction(function () use ($pdf, $actor, &$files) {
                $this->facts();
                $org = new Organisation;
                $org->fill(['name' => self::P.'Example County Council', 'organisation_type' => 'local_authority', 'relationship_status' => 'prospect', 'country' => 'GB']);
                $org->save();

                foreach ($this->proposals() as $key => $spec) {
                    $p = $this->proposal($org, $spec);
                    ['snapshot' => $s, 'blockers' => $b] = $pdf->proposalSnapshot($p, 'v1', now()->format('j F Y'));
                    if ($b !== []) {
                        throw new RuntimeException('Blocked: '.implode(' ', $b));
                    }
                    $files["proposal-{$key}.pdf"] = $pdf->renderProposal($s, false);
                    if ($key === 'software-engineering') {
                        $files['proposal-software-engineering-draft.pdf'] = $pdf->renderProposal($pdf->proposalSnapshot($p, 'Draft', now()->format('j F Y'))['snapshot'], true);
                    }
                }

                $long = $this->proposal($org, ['type' => 'custom', 'title' => 'Deliberately Long Proposal Title to Test Wrapping Across the Cover and Running Header',
                    'summary' => str_repeat('This deliberately long paragraph checks wrapping, spacing and page breaks without clipping or overlap. ', 12),
                    'deliverables' => array_map(fn ($i) => "Deliverable {$i} with a longer description to check list wrapping in the PDF", range(1, 14)),
                    'milestones' => array_map(fn ($i) => ['title' => "Milestone {$i}", 'timing' => "Week {$i}"], range(1, 12))]);
                $files['proposal-stress-long-content.pdf'] = $pdf->renderProposal($pdf->proposalSnapshot($long, 'v1', now()->format('j F Y'))['snapshot'], false);

                $fixed = $this->quotation($actor, $org, 'Fixed-price platform build', 'fixed', [
                    ['description' => 'Discovery and service design', 'unit' => 'fixed', 'quantity' => '1', 'unit_price' => '7500.00'],
                    ['description' => 'Build, test and accessibility review', 'unit' => 'fixed', 'quantity' => '1', 'unit_price' => '31250.00'],
                    ['description' => 'Launch and hypercare support', 'unit' => 'day', 'quantity' => '6', 'unit_price' => '675.00', 'discount_percent' => '12.5'],
                    ['description' => 'Rounding check: unit price entered as 33.335', 'unit' => 'item', 'quantity' => '3', 'unit_price' => '33.335'],
                ]);
                $files['quotation-fixed-price.pdf'] = $pdf->renderQuotation($pdf->quotationSnapshot($fixed, 'v1', now()->format('j F Y'))['snapshot'], false);
                $files['quotation-fixed-price-draft.pdf'] = $pdf->renderQuotation($pdf->quotationSnapshot($fixed, 'Draft', now()->format('j F Y'))['snapshot'], true);

                $retainer = $this->quotation($actor, $org, 'Managed service retainer', 'monthly_retainer', [
                    ['description' => 'Monthly support and maintenance retainer', 'unit' => 'month', 'quantity' => '12', 'unit_price' => '2950.00'],
                    ['description' => 'Quarterly security review', 'unit' => 'item', 'quantity' => '4', 'unit_price' => '1200.00'],
                ]);
                $files['quotation-retainer.pdf'] = $pdf->renderQuotation($pdf->quotationSnapshot($retainer, 'v1', now()->format('j F Y'))['snapshot'], false);

                throw new SampleRollback;
            });
        } catch (SampleRollback) {
            // Intended: nothing generated here is kept in the database.
        }

        foreach ($files as $name => $bytes) {
            File::put($out.DIRECTORY_SEPARATOR.$name, $bytes);
            $this->line("Wrote {$name} (".number_format(strlen($bytes) / 1024, 0).' KB)');
        }

        return self::SUCCESS;
    }

    private function facts(): void
    {
        foreach ([['legal', 'legal_name', self::P.'Whizzonby Example Ltd'], ['legal', 'company_number', '00000000'], ['company', 'website', 'https://example.test'],
            ['contact', 'general_email', 'hello@example.test'], ['contact', 'procurement_email', 'procurement@example.test']] as [$g, $k, $v]) {
            $s = SiteSetting::query()->firstOrNew(['group' => $g, 'key' => $k]);
            $s->value = $v;
            $s->save();
            $s->forceFill(['is_verified' => true, 'is_public' => true])->save();
        }
    }

    /** @return array<string, array<string,mixed>> */
    private function proposals(): array
    {
        return [
            'software-engineering' => ['type' => 'software_development', 'title' => 'Resident services portal',
                'summary' => 'A secure, accessible portal that lets residents report issues, track progress and receive updates, replacing manual email and spreadsheet handling.'],
            'cloud-infrastructure' => ['type' => 'cloud_devops', 'title' => 'Cloud migration and platform hardening',
                'summary' => 'Move the case management system to a managed cloud platform with infrastructure as code, automated backups and monitored deployments.'],
            'consultancy' => ['type' => 'technical_consultancy', 'title' => 'Technology strategy and architecture review',
                'summary' => 'A six-week review of current systems, risks and options, ending with a prioritised roadmap and an architecture the team can maintain.'],
            'procurement-response' => ['type' => 'procurement_response', 'title' => 'Response to the digital booking services tender',
                'summary' => 'Our response to the published requirement for an online booking service, structured to follow the buyer\'s evaluation criteria.'],
        ];
    }

    /** @param array<string,mixed> $spec */
    private function proposal(Organisation $org, array $spec): Proposal
    {
        $p = new Proposal;
        $p->fill(['title' => self::P.$spec['title'], 'organisation_id' => $org->id, 'proposal_type' => $spec['type'], 'currency' => 'GBP',
            'validity_on' => today()->addDays(45), 'responsible_id' => auth()->id(),
            'executive_summary' => $spec['summary'],
            'client_requirements' => 'Reduce manual handling, improve the experience for users, and meet accessibility and data protection obligations.',
            'proposed_solution' => 'A modular web application with role-based access, audit history, automated tests and documented operating procedures.',
            'scope_of_work' => "Discovery and design\nBuild and integration\nTesting, including accessibility\nDeployment and handover",
            'deliverables' => $spec['deliverables'] ?? ['Discovery report and service design', 'Production system', 'Operating and handover documentation'],
            'methodology' => 'Short iterations with fortnightly demonstrations, a shared backlog and agreed acceptance criteria for each release.',
            'milestones' => $spec['milestones'] ?? [['title' => 'Discovery complete', 'timing' => 'Week 2'], ['title' => 'Beta', 'timing' => 'Week 8'], ['title' => 'Live', 'timing' => 'Week 12']],
            'assumptions' => 'The client provides timely access to stakeholders, data and environments.',
            'client_responsibilities' => 'Nominate a product owner and attend fortnightly reviews.',
            'exclusions' => 'Hosting and third-party licence costs are paid directly by the client.',
            'commercial_terms' => 'Prices exclude any applicable tax. Payment within 30 days of invoice.',
            'security_quality' => 'Peer code review, automated tests, dependency checks and least-privilege access are part of delivery.',
            'next_steps' => 'Confirm scope, agree a start date and sign the agreement.']);
        $p->forceFill(['is_fixture' => true])->save();

        return $p;
    }

    /** @param list<array<string,string>> $lines */
    private function quotation(User $actor, Organisation $org, string $title, string $model, array $lines): Quotation
    {
        $q = new Quotation;
        $q->fill(['title' => self::P.$title, 'organisation_id' => $org->id, 'currency' => 'GBP', 'pricing_model' => $model,
            'issue_on' => today(), 'validity_on' => today()->addDays(30), 'payment_terms' => 'Payment within 30 days of invoice.',
            'notes' => null]);
        $q->forceFill(['is_fixture' => true])->save();
        app(QuotationWorkflow::class)->saveLines($q, $actor, $lines);

        return $q->refresh();
    }
}

/** @internal rolls the sample transaction back */
final class SampleRollback extends RuntimeException {}

<?php

namespace App\Modules\Commercial;

use App\Modules\Commercial\Models\Proposal;
use App\Modules\Commercial\Models\Quotation;
use App\Modules\Commercial\Models\QuotationVersion;
use App\Modules\Portfolio\Models\Project;
use App\Modules\Procurement\Pdf\PdfRenderer;
use App\Modules\Settings\SettingsRegistry;

/**
 * Builds the data snapshots behind proposal and quotation PDFs and renders them with the
 * Sprint 4 Dompdf renderer (no network, chrooted to resources/pdf, escaped data only: ADR-031).
 *
 * Only verified company facts and publicly approved portfolio projects are used. Anything
 * missing is listed as a blocker: drafts can be previewed (watermarked), but approval and
 * external release are refused until the blockers are resolved (spec §24).
 */
class CommercialPdf
{
    public const DRAFT_WATERMARK = 'DRAFT: NOT FOR RELEASE';

    public function __construct(private readonly PdfRenderer $renderer) {}

    /** @return array<string,?string> */
    public function company(): array
    {
        $email = SettingsRegistry::verifiedValue('contact', 'procurement_email') ?? SettingsRegistry::verifiedValue('contact', 'general_email');

        return [
            'legal_name' => SettingsRegistry::verifiedValue('legal', 'legal_name'),
            'company_number' => SettingsRegistry::verifiedValue('legal', 'company_number'),
            'website' => SettingsRegistry::verifiedValue('company', 'website'),
            'email' => is_string($email) ? $email : null,
        ];
    }

    /** @return list<string> */
    public function companyBlockers(): array
    {
        $c = $this->company();

        return array_values(array_filter([
            blank($c['legal_name']) ? 'The registered legal name is not verified (Company Settings → Legal Information).' : null,
            blank($c['email']) ? 'No verified contact email (procurement or general) in Company Settings → Contact Details.' : null,
        ]));
    }

    /** @return array{snapshot: array<string,mixed>, blockers: list<string>} */
    public function proposalSnapshot(Proposal $p, string $versionLabel, string $issueDate): array
    {
        $p->loadMissing(['organisation', 'contact', 'responsible', 'quotation.currentVersion', 'projects']);
        $blockers = $this->companyBlockers();
        foreach ([
            'title' => 'Add a title.',
            'organisation_id' => 'Choose the recipient organisation.',
            'executive_summary' => 'Write the executive summary.',
            'scope_of_work' => 'Describe the scope of work.',
            'validity_on' => 'Set the validity date.',
        ] as $field => $message) {
            if (blank($p->{$field})) {
                $blockers[] = $message;
            }
        }
        if ($p->validity_on !== null && $p->validity_on->isPast()) {
            $blockers[] = 'The validity date has passed.';
        }
        if (empty($p->deliverables)) {
            $blockers[] = 'List at least one deliverable.';
        }

        $quotation = null;
        if ($p->quotation !== null) {
            $version = $p->quotation->currentVersion;
            if ($version === null) {
                $blockers[] = "The linked quotation {$p->quotation->reference} has not been approved.";
            } else {
                if ($p->currency !== null && $p->quotation->currency !== $p->currency) {
                    $blockers[] = 'The linked quotation is in a different currency from the proposal.';
                }
                $quotation = $this->quotationSummary($version);
            }
        }

        $projects = [];
        foreach ($p->projects as $project) {
            /** @var Project $project */
            if (! $project->isPubliclyVisible()) {
                $blockers[] = "Project \"{$project->title}\" is not approved and published. Only approved experience can be referenced.";

                continue;
            }
            $projects[] = ['title' => $project->title, 'classification' => $project->classification->label(), 'summary' => $project->summary];
        }

        $snapshot = [
            'reference' => $p->reference,
            'title' => $p->title,
            'version' => $versionLabel,
            'issue_date' => $issueDate,
            'proposal_type' => $p->proposal_type->label(),
            'organisation' => $p->organisation?->name,
            'contact' => $p->contact ? trim($p->contact->full_name.($p->contact->job_title ? ", {$p->contact->job_title}" : '')) : null,
            'responsible' => $p->responsible?->name,
            'currency' => $p->currency,
            'validity_on' => $p->validity_on?->format('j F Y'),
            'executive_summary' => $p->executive_summary,
            'client_requirements' => $p->client_requirements,
            'proposed_solution' => $p->proposed_solution,
            'scope_of_work' => $p->scope_of_work,
            'deliverables' => array_values(array_filter($p->deliverables ?? [], fn (string $d) => trim($d) !== '')),
            'methodology' => $p->methodology,
            'milestones' => array_values(array_filter($p->milestones ?? [], fn (array $m) => filled($m['title']))),
            'assumptions' => $p->assumptions,
            'client_responsibilities' => $p->client_responsibilities,
            'exclusions' => $p->exclusions,
            'commercial_terms' => $p->commercial_terms,
            'pricing_summary' => $p->pricing_summary,
            'security_quality' => $p->security_quality,
            'next_steps' => $p->next_steps,
            'quotation' => $quotation,
            'projects' => $projects,
            'company' => $this->company(),
        ];

        return ['snapshot' => $snapshot, 'blockers' => array_values(array_unique($blockers))];
    }

    /** @param list<string> $missing */
    public function renderProposal(array $snapshot, bool $draft, array $missing = []): string
    {
        $html = view('pdf.proposal', ['p' => $snapshot, 'draft' => $draft, 'missing' => $missing, 'logo' => 'images/logo.png'])->render();

        return $this->renderer->render($html, $snapshot['reference'].' '.$snapshot['title'], $draft ? self::DRAFT_WATERMARK : null);
    }

    /** @return array{snapshot: array<string,mixed>, blockers: list<string>} */
    public function quotationSnapshot(Quotation $q, string $versionLabel, string $issueDate): array
    {
        $q->loadMissing(['organisation', 'contact', 'items.taxRate']);
        $blockers = $this->companyBlockers();
        if ($q->items->isEmpty()) {
            $blockers[] = 'Add at least one line.';
        }
        if ($q->organisation_id === null) {
            $blockers[] = 'Choose the recipient organisation.';
        }
        if ($q->validity_on === null) {
            $blockers[] = 'Set the validity date.';
        } elseif ($q->validity_on->isPast()) {
            $blockers[] = 'The validity date has passed.';
        }
        foreach ($q->items as $item) {
            if ($item->commercial_tax_rate_id !== null && ! ($item->taxRate?->isUsable() ?? false)) {
                $blockers[] = "Line \"{$item->description}\" uses a tax rate that is not approved and active.";
            }
        }

        $lines = $q->items->map(fn ($i) => [
            'description' => $i->description,
            'unit' => $i->unit->label(),
            'quantity' => (string) $i->quantity,
            'unit_price' => Money::format((string) $i->unit_price, $q->currency),
            'unit_price_raw' => (string) $i->unit_price,
            'discount_percent' => (string) $i->discount_percent,
            'tax_percent' => (string) $i->tax_percent,
            'tax_rate' => $i->taxRate?->label(),
            'line_subtotal' => (string) $i->line_subtotal,
            'line_discount' => (string) $i->line_discount,
            'line_tax' => (string) $i->line_tax,
            'line_total' => Money::format((string) $i->line_total, $q->currency),
            'line_total_raw' => (string) $i->line_total,
        ])->values()->all();
        $taxed = $q->items->filter(fn ($i) => (string) $i->tax_percent !== '0.00');

        $snapshot = [
            'reference' => $q->reference,
            'title' => $q->title,
            'version' => $versionLabel,
            'issue_date' => $issueDate,
            'organisation' => $q->organisation?->name,
            'contact' => $q->contact?->full_name,
            'currency' => $q->currency,
            'pricing_model' => $q->pricing_model->label(),
            'validity_on' => $q->validity_on?->format('j F Y'),
            'payment_terms' => $q->payment_terms,
            'notes' => $q->notes,
            'lines' => $lines,
            'subtotal' => Money::format((string) $q->subtotal, $q->currency),
            'discount_total' => Money::format((string) $q->discount_total, $q->currency),
            'discount_total_raw' => (string) $q->discount_total,
            'tax_total' => Money::format((string) $q->tax_total, $q->currency),
            'tax_total_raw' => (string) $q->tax_total,
            'total' => Money::format((string) $q->total, $q->currency),
            'total_raw' => (string) $q->total,
            'tax_note' => $taxed->isEmpty()
                ? 'No tax has been applied: tax is added only where an approved rate applies.'
                : 'Tax applied at approved rates: '.$taxed->map(fn ($i) => $i->taxRate?->label())->filter()->unique()->implode('; ').'.',
            'company' => $this->company(),
        ];

        return ['snapshot' => $snapshot, 'blockers' => array_values(array_unique($blockers))];
    }

    /** @param list<string> $missing */
    public function renderQuotation(array $snapshot, bool $draft, array $missing = []): string
    {
        $html = view('pdf.quotation', ['q' => $snapshot, 'draft' => $draft, 'missing' => $missing, 'logo' => 'images/logo.png'])->render();

        return $this->renderer->render($html, 'Quotation '.$snapshot['reference'], $draft ? self::DRAFT_WATERMARK : null);
    }

    /** @return array<string,mixed> what a proposal shows of an approved quotation version */
    private function quotationSummary(QuotationVersion $v): array
    {
        $s = $v->snapshot;

        return [
            'reference' => $s['reference'], 'version' => $s['version'], 'currency' => $s['currency'],
            'lines' => array_map(fn ($l) => ['description' => $l['description'], 'quantity' => $l['quantity'], 'unit' => $l['unit'],
                'unit_price' => $l['unit_price'], 'line_total' => $l['line_total']], $s['lines']),
            'discount_total' => $s['discount_total'], 'discount_total_raw' => $s['discount_total_raw'],
            'tax_total' => $s['tax_total'], 'tax_total_raw' => $s['tax_total_raw'], 'total' => $s['total'], 'tax_note' => $s['tax_note'],
        ];
    }
}

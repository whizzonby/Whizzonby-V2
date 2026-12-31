<?php

namespace App\Modules\Commercial;

use App\Modules\Audit\AuditLogger;
use App\Modules\Commercial\Enums\CommercialDocumentType;
use App\Modules\Commercial\Enums\QuotationStatus;
use App\Modules\Commercial\Models\CommercialDocument;
use App\Modules\Commercial\Models\Quotation;
use App\Modules\Commercial\Models\QuotationItem;
use App\Modules\Commercial\Models\QuotationVersion;
use App\Modules\Commercial\Models\TaxRate;
use App\Modules\Identity\Approvals\ApprovalDomain;
use App\Modules\Identity\Approvals\ApprovalPolicies;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Permission;
use App\Modules\Notifications\NotificationCentre;
use App\Modules\Notifications\NotificationType;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Quotation pricing and lifecycle (spec §26–§27).
 *
 *   Draft/Returned ─submit─▶ In review ─approve─▶ Approved ─issue─▶ Issued ─▶ Accepted | Rejected
 *   any open ─withdraw─▶ Withdrawn;  Approved/Issued ─revise─▶ Draft;  validity passed ─▶ Expired
 *
 * - recalculate() is the only writer of line amounts and totals (QuotationCalculator, decimal).
 *   Only approved, active tax rates can be applied; the rate is snapshotted onto the line.
 * - Approval re-checks every line, freezes an immutable QuotationVersion and renders its PDF.
 * - Four-eyes applies (Quotations domain). Payment processing and invoicing are out of scope.
 */
class QuotationWorkflow
{
    private static int $depth = 0;

    public function __construct(
        private readonly QuotationCalculator $calculator,
        private readonly CommercialPdf $pdf,
        private readonly CommercialDocuments $documents,
        private readonly ApprovalPolicies $policies,
    ) {}

    public static function isTransitioning(): bool
    {
        return self::$depth > 0;
    }

    /**
     * Replaces the quotation's lines and recalculates every amount.
     *
     * @param  list<array<string,mixed>>  $lines  form rows: description, unit, quantity, unit_price, discount_percent, commercial_tax_rate_id
     */
    public function saveLines(Quotation $q, User $actor, array $lines): void
    {
        $this->authorise($actor, Permission::QuotationsManage);
        if (! $q->isEditable()) {
            throw ValidationException::withMessages(['items' => 'This quotation is locked. Start a revision to change it.']);
        }
        DB::transaction(function () use ($q, $lines) {
            $q->items()->delete();
            foreach ($lines as $i => $line) {
                $item = new QuotationItem;
                $item->fill([
                    'description' => mb_substr(trim((string) ($line['description'] ?? '')), 0, 500),
                    'unit' => $line['unit'] ?? 'item',
                    'quantity' => (string) ($line['quantity'] ?? '0'),
                    'unit_price' => (string) ($line['unit_price'] ?? '0'),
                    'discount_percent' => (string) (($line['discount_percent'] ?? null) ?: '0'),
                    'commercial_tax_rate_id' => $line['commercial_tax_rate_id'] ?? null,
                    'sort_order' => $i,
                ]);
                if ($item->description === '') {
                    throw ValidationException::withMessages(['items' => 'Every line needs a description.']);
                }
                $item->quotation_id = $q->id;
                $item->save();
            }
            $this->recalculate($q);
        });
    }

    /** Recalculates every line and the totals from the stored lines. */
    public function recalculate(Quotation $q): void
    {
        $items = $q->items()->with('taxRate')->get();
        $lines = [];
        foreach ($items as $item) {
            $rate = $item->commercial_tax_rate_id !== null ? $item->taxRate : null;
            if ($item->commercial_tax_rate_id !== null && ! ($rate instanceof TaxRate && $rate->isUsable())) {
                throw ValidationException::withMessages(['items' => "Line \"{$item->description}\" uses a tax rate that is not approved and active."]);
            }
            $lines[] = ['quantity' => (string) $item->quantity, 'unit_price' => (string) $item->unit_price,
                'discount_percent' => (string) $item->discount_percent, 'tax_percent' => $rate ? (string) $rate->rate : '0'];
        }
        $totals = $this->calculator->totals($lines, $q->currency);
        self::$depth++;
        try {
            foreach ($items as $i => $item) {
                $l = $totals['lines'][$i];
                $item->forceFill(['tax_percent' => $lines[$i]['tax_percent'], 'line_subtotal' => $l['subtotal'], 'line_discount' => $l['discount'],
                    'line_tax' => $l['tax'], 'line_total' => $l['total']])->save();
            }
            $q->forceFill(['subtotal' => $totals['subtotal'], 'discount_total' => $totals['discount_total'], 'tax_total' => $totals['tax_total'],
                'total' => $totals['total']])->save();
        } finally {
            self::$depth--;
        }
        $q->unsetRelation('items');
    }

    public function preview(Quotation $q, User $actor): string
    {
        if (! $actor->canDo(Permission::QuotationsView)) {
            throw new AuthorizationException('You are not permitted to preview quotations.');
        }
        $built = $this->pdf->quotationSnapshot($q, 'Draft', now()->format('j F Y'));

        return $this->pdf->renderQuotation($built['snapshot'], true, $built['blockers']);
    }

    public function submitForReview(Quotation $q, User $actor): void
    {
        $this->authorise($actor, Permission::QuotationsManage);
        $this->recalculate($q);
        $blockers = $this->pdf->quotationSnapshot($q, 'check', now()->format('j F Y'))['blockers'];
        if ($blockers !== []) {
            throw ValidationException::withMessages(['quotation' => $blockers]);
        }
        $this->transition($q, $actor, [QuotationStatus::Draft, QuotationStatus::Returned], QuotationStatus::InReview, 'submitted_for_review', null,
            fn (Quotation $x) => $x->submitted_for_review_by = $actor->id);
        $approvers = User::query()->active()->get()->filter(fn (User $u) => $u->canDo(Permission::QuotationsApprove) && $u->id !== $actor->id);
        app(NotificationCentre::class)->send($approvers, NotificationType::QuotationReview, "Quotation awaiting review: {$q->reference}", $q->title,
            NotificationCentre::adminUrl("commercial/quotations/{$q->id}/edit"), "quotation:{$q->id}:review:".($q->versions()->max('version_number') + 1));
    }

    public function returnForRevision(Quotation $q, User $actor, string $note): void
    {
        $this->authorise($actor, Permission::QuotationsApprove);
        if (blank($note)) {
            throw ValidationException::withMessages(['note' => 'Explain what needs to change.']);
        }
        $this->transition($q, $actor, [QuotationStatus::InReview], QuotationStatus::Returned, 'returned', $note);
    }

    public function approve(Quotation $q, User $actor, ?string $note = null): QuotationVersion
    {
        $this->authorise($actor, Permission::QuotationsApprove);
        if ($q->status !== QuotationStatus::InReview) {
            throw ValidationException::withMessages(['status' => 'Only quotations in review can be approved.']);
        }
        $selfNote = $this->policies->checkApproval(ApprovalDomain::Quotations, $actor, [$q->content_updated_by, $q->submitted_for_review_by]);
        $this->recalculate($q);
        $number = (int) $q->versions()->max('version_number') + 1;
        $built = $this->pdf->quotationSnapshot($q->refresh(), (string) $number, now()->format('j F Y'));
        if ($built['blockers'] !== []) {
            throw ValidationException::withMessages(['approval' => $built['blockers']]);
        }
        $bytes = $this->pdf->renderQuotation($built['snapshot'], false);
        $fullNote = ApprovalPolicies::joinNotes([$note, $selfNote]);

        $version = DB::transaction(function () use ($q, $actor, $number, $built, $bytes, $fullNote) {
            $document = CommercialDocument::query()->where('quotation_id', $q->id)->where('document_type', CommercialDocumentType::Quotation)->first();
            if ($document === null) {
                $document = new CommercialDocument;
                $document->fill(['title' => "Quotation {$q->reference}: {$q->title}", 'document_type' => CommercialDocumentType::Quotation,
                    'organisation_id' => $q->organisation_id, 'commercial_opportunity_id' => $q->commercial_opportunity_id,
                    'quotation_id' => $q->id, 'proposal_id' => $q->proposal_id, 'is_confidential' => true]);
                $document->forceFill(['is_fixture' => $q->is_fixture])->save();
            }
            $docVersion = $this->documents->storeGenerated($document, $bytes, "{$q->reference}-v{$number}.pdf", "Approved quotation version {$number}", $actor);
            $json = json_encode($built['snapshot'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}';
            $v = new QuotationVersion;
            $v->forceFill([
                'quotation_id' => $q->id, 'version_number' => $number, 'snapshot' => $built['snapshot'], 'snapshot_sha256' => hash('sha256', $json),
                'prepared_by' => $q->content_updated_by, 'approved_by' => $actor->id, 'approved_at' => now(),
                'approval_note' => $fullNote ? mb_substr($fullNote, 0, 500) : null, 'commercial_document_version_id' => $docVersion->id,
            ])->save();
            $this->transition($q, $actor, [QuotationStatus::InReview], QuotationStatus::Approved, 'approved', $fullNote);

            return $v;
        });
        app(AuditLogger::class)->record('quotation.approved', $q, ApprovalPolicies::joinNotes(["Version {$number} approved: {$q->currency} {$q->total}.", $selfNote]));

        return $version;
    }

    /** Records that the approved quotation was issued to the client (outside the platform). */
    public function issue(Quotation $q, User $actor): void
    {
        $this->authorise($actor, Permission::QuotationsManage);
        $this->policies->checkPublication(ApprovalDomain::Quotations, $actor, $q->currentVersion?->approved_by, 'issue');
        $this->transition($q, $actor, [QuotationStatus::Approved], QuotationStatus::Issued, 'issued', null, function (Quotation $x) {
            $x->issued_at = now();
            $x->issue_on ??= today();
        });
    }

    public function recordOutcome(Quotation $q, User $actor, bool $accepted, string $note): void
    {
        $this->authorise($actor, Permission::QuotationsManage);
        if (blank($note)) {
            throw ValidationException::withMessages(['note' => $accepted ? 'Record the written acceptance (who, when, reference).' : 'Record the reason given.']);
        }
        $this->transition($q, $actor, [QuotationStatus::Issued], $accepted ? QuotationStatus::Accepted : QuotationStatus::Rejected,
            $accepted ? 'accepted' : 'rejected', $note, fn (Quotation $x) => $x->close_reason = $note);
    }

    public function withdraw(Quotation $q, User $actor, string $reason): void
    {
        $this->authorise($actor, Permission::QuotationsManage);
        if (blank($reason)) {
            throw ValidationException::withMessages(['reason' => 'Give the reason for withdrawing.']);
        }
        $this->transition($q, $actor, [QuotationStatus::Draft, QuotationStatus::Returned, QuotationStatus::InReview, QuotationStatus::Approved, QuotationStatus::Issued],
            QuotationStatus::Withdrawn, 'withdrawn', $reason, fn (Quotation $x) => $x->close_reason = $reason);
    }

    public function revise(Quotation $q, User $actor): void
    {
        $this->authorise($actor, Permission::QuotationsManage);
        $this->transition($q, $actor, [QuotationStatus::Approved, QuotationStatus::Issued], QuotationStatus::Draft, 'revision_started', null, function (Quotation $x) use ($actor) {
            $x->submitted_for_review_by = null;
            $x->content_updated_by = $actor->id;
        });
    }

    public function expireOverdue(): int
    {
        $n = 0;
        Quotation::query()->whereIn('status', [QuotationStatus::Approved->value, QuotationStatus::Issued->value])->whereNotNull('validity_on')
            ->whereDate('validity_on', '<', today())->each(function (Quotation $q) use (&$n) {
                $this->transition($q, null, [QuotationStatus::Approved, QuotationStatus::Issued], QuotationStatus::Expired, 'expired', 'The validity date passed.');
                $n++;
            });

        return $n;
    }

    private function transition(Quotation $q, ?User $actor, array $from, QuotationStatus $to, string $action, ?string $note, ?callable $apply = null): void
    {
        DB::transaction(function () use ($q, $from, $to, $apply) {
            /** @var Quotation $locked */
            $locked = Quotation::query()->lockForUpdate()->findOrFail($q->id);
            if (! in_array($locked->status, $from, true)) {
                throw ValidationException::withMessages(['status' => "This action isn't available while the quotation is {$locked->status->label()}."]);
            }
            self::$depth++;
            try {
                if ($apply) {
                    $apply($locked);
                }
                $locked->status = $to;
                $locked->save();
            } finally {
                self::$depth--;
            }
            $q->setRawAttributes($locked->getAttributes(), true);
        });
        app(AuditLogger::class)->record("quotation.{$action}", $q, $note ? mb_substr($note, 0, 200) : null);
    }

    private function authorise(User $actor, Permission $permission): void
    {
        if (! $actor->canDo($permission)) {
            throw new AuthorizationException('You are not permitted to perform this action.');
        }
    }
}

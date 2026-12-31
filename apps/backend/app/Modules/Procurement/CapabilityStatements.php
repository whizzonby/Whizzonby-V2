<?php

namespace App\Modules\Procurement;

use App\Modules\Audit\AuditLogger;
use App\Modules\Content\Models\Service;
use App\Modules\Content\PublicContent;
use App\Modules\Identity\Approvals\ApprovalDomain;
use App\Modules\Identity\Approvals\ApprovalPolicies;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Permission;
use App\Modules\Portfolio\Models\Industry;
use App\Modules\Portfolio\Models\Project;
use App\Modules\Portfolio\PublicPortfolio;
use App\Modules\Procurement\Enums\DocumentCategory;
use App\Modules\Procurement\Enums\DocumentVisibility;
use App\Modules\Procurement\Enums\StatementStatus;
use App\Modules\Procurement\Enums\VersionStatus;
use App\Modules\Procurement\Models\CapabilityStatement;
use App\Modules\Procurement\Models\CapabilityStatementVersion;
use App\Modules\Procurement\Models\ProcurementDocument;
use App\Modules\Procurement\Models\SupplierCredential;
use App\Modules\Procurement\Pdf\PdfRenderer;
use App\Modules\Settings\PublicSettings;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Capability statement generation and workflow (spec §22–§24).
 *
 *   Draft ─submit─▶ In review ─approve─▶ Approved ─publish─▶ Published ─withdraw─▶ Withdrawn
 *     ▲                │ return            (PDF generated,       (in the document library)
 *     └────────────────┘                    snapshot frozen)
 *   Published ─(a source claim is withdrawn or expires)─▶ Needs review (distribution stopped)
 *
 * Content rules:
 * - Only approved, public data goes in: verified and published company facts, published
 *   services and industries, published projects, and verified, current company credentials.
 *   Selected items that aren't public are left out and reported as blockers.
 * - Optional sections with no approved content are omitted, never padded.
 * - Approval is refused while essential facts (legal name, company overview, contact address)
 *   are missing.
 * - Drafts can be previewed at any time with a DRAFT watermark; previews are never stored.
 * - Approval renders the final PDF from a frozen snapshot and stores it once, as an immutable
 *   version in the document library. Nothing is regenerated silently afterwards.
 */
class CapabilityStatements
{
    private static int $depth = 0;

    public const DRAFT_WATERMARK = 'DRAFT: NOT APPROVED';

    public function __construct(
        private readonly PublicSettings $settings,
        private readonly PublicContent $content,
        private readonly PublicPortfolio $portfolio,
        private readonly PdfRenderer $renderer,
        private readonly DocumentStorage $storage,
        private readonly DocumentWorkflow $documents,
    ) {}

    public static function isTransitioning(): bool
    {
        return self::$depth > 0;
    }

    /**
     * The data a statement would be generated from right now, plus what's missing.
     *
     * @return array{snapshot: array<string,mixed>, blockers: list<string>, omitted: list<string>}
     */
    public function gather(CapabilityStatement $s, ?string $versionLabel = null): array
    {
        $s->loadMissing(['template', 'services', 'industries', 'projects', 'credentials']);
        $groups = $this->settings->get()['groups'];
        $legal = $groups['legal'] ?? [];
        $company = $groups['company'] ?? [];
        $contact = $groups['contact'] ?? [];
        $branding = $groups['branding'] ?? [];
        $blockers = [];
        $omitted = [];

        $contactEmail = $contact[$s->contact_setting] ?? null;
        if (blank($legal['legal_name'] ?? null)) {
            $blockers[] = 'The registered legal name is not verified and published (Company Settings → Legal Information).';
        }
        if (blank($company['description'] ?? null)) {
            $blockers[] = 'The short company description is not verified and published (Company Settings → Company Information).';
        }
        if (blank($contactEmail)) {
            $blockers[] = 'The selected contact address ('.str_replace('_', ' ', $s->contact_setting).') is not verified and published.';
        }

        $services = [];
        foreach ($s->services as $service) {
            $detail = $service->isPublished() ? $this->content->service($service->slug) : null;
            if ($detail === null) {
                $blockers[] = "Selected service \"{$service->title}\" is not published. Remove it or publish it.";

                continue;
            }
            $services[] = [
                'title' => $detail['title'],
                'summary' => $detail['summary'],
                'capabilities' => array_slice(array_values(array_filter(array_map(
                    fn ($c) => is_array($c) ? (string) ($c['title'] ?? '') : (string) $c, $detail['capabilities']))), 0, 5),
                'deliverables' => array_slice(array_values($detail['deliverables']), 0, 4),
            ];
        }
        if ($services === []) {
            $blockers[] = 'Select at least one published service.';
        }

        $industries = [];
        foreach ($s->industries as $industry) {
            if (! $industry->isPublished()) {
                $blockers[] = "Selected industry \"{$industry->title}\" is not published.";

                continue;
            }
            $industries[] = ['title' => $industry->title, 'summary' => $industry->summary];
        }

        $projects = [];
        $technologies = [];
        foreach ($s->projects as $project) {
            $public = $this->portfolio->project($project->slug);
            if ($public === null) {
                $blockers[] = "Selected project \"{$project->title}\" is not approved and published. Only published projects can appear.";

                continue;
            }
            $tech = array_map(fn (array $t) => $t['name'], $public['technologies'] ?? []);
            $technologies = [...$technologies, ...$tech];
            $projects[] = [
                'title' => $public['title'],
                'classification' => $public['classification']['label'],
                'status' => $public['implementation_status']['label'],
                'summary' => $public['summary'],
                'technologies' => array_slice($tech, 0, 8),
            ];
        }
        if ($projects === []) {
            $omitted[] = 'Approved engineering experience (no published projects selected)';
        }
        if ($technologies === []) {
            foreach ($services as $svc) {
                $detail = $this->content->service(Service::query()->where('title', $svc['title'])->value('slug') ?? '');
                $technologies = [...$technologies, ...array_slice($detail['technologies'] ?? [], 0, 6)];
            }
        }

        $credentials = [];
        foreach ($s->credentials as $credential) {
            $listed = SupplierCredential::query()->publiclyListed()->whereKey($credential->id)->exists();
            if (! $listed) {
                $blockers[] = "Selected credential \"{$credential->name}\" is not verified, current and approved for publication.";

                continue;
            }
            $credentials[] = array_filter([
                'name' => $credential->name,
                'issuer' => $credential->issuer,
                'scope' => $credential->scope,
                'expires_on' => $credential->expiry_date?->format('j M Y'),
            ]);
        }
        if ($credentials === []) {
            $omitted[] = 'Verified certifications (none selected or none verified)';
        }
        foreach (['methodology' => 'Delivery methodology', 'security_quality' => 'Security and quality approach'] as $field => $label) {
            if (blank($s->{$field})) {
                $omitted[] = $label.' (not written)';
            }
        }

        $snapshot = [
            'template' => ['key' => $s->template->key, 'name' => $s->template->name],
            'title' => $s->title,
            'audience' => $s->intended_audience ?: $s->template->audience,
            'positioning' => $s->positioning,
            'methodology' => $s->methodology,
            'security_quality' => $s->security_quality,
            'company' => array_filter([
                'brand_name' => $branding['brand_name'] ?? 'Whizzonby',
                'description' => $company['description'] ?? null,
                'legal_name' => $legal['legal_name'] ?? null,
                'trading_name' => $legal['trading_name'] ?? null,
                'company_type' => $legal['company_type'] ?? null,
                'company_number' => $legal['company_number'] ?? null,
                'country_of_incorporation' => $company['country_of_incorporation'] ?? null,
                'registered_office' => $legal['registered_office'] ?? null,
                'website' => $company['website'] ?? null,
            ], fn ($v) => filled($v)),
            'contact' => array_filter([
                'label' => $contact['procurement_contact'] ?? null,
                'email' => $contactEmail,
                'phone' => $contact['phone'] ?? null,
            ], fn ($v) => filled($v)),
            'services' => $services,
            'industries' => $industries,
            'projects' => $projects,
            'technologies' => array_values(array_slice(array_unique($technologies), 0, 24)),
            'credentials' => $credentials,
            'version' => $versionLabel,
        ];

        return ['snapshot' => $snapshot, 'blockers' => array_values(array_unique($blockers)), 'omitted' => $omitted];
    }

    /** Draft preview with a watermark. Never stored. Approvers may preview what they are asked to approve. */
    public function preview(CapabilityStatement $s, User $actor): string
    {
        if (! $actor->canDo(Permission::CapabilitiesGenerate) && ! $actor->canDo(Permission::CapabilitiesApprove)) {
            throw new AuthorizationException('You are not permitted to preview capability statements.');
        }
        $gathered = $this->gather($s, 'Draft');

        return $this->render($gathered['snapshot'], now()->format('j F Y'), self::DRAFT_WATERMARK, $gathered['blockers']);
    }

    /** Renders a stored snapshot (also used by the fixture samples). @param list<string> $missing */
    public function render(array $snapshot, string $issueDate, ?string $watermark = null, array $missing = []): string
    {
        $html = view('pdf.capability-statement', [
            's' => $snapshot,
            'issueDate' => $issueDate,
            'draft' => $watermark !== null,
            'missing' => $missing,
            'logo' => 'images/logo.png',
        ])->render();

        return $this->renderer->render($html, (string) $snapshot['title'], $watermark);
    }

    public function submit(CapabilityStatement $s, User $actor): void
    {
        $this->authorise($actor, Permission::CapabilitiesGenerate);
        $this->transition($s, [StatementStatus::Draft, StatementStatus::NeedsReview, StatementStatus::Withdrawn], StatementStatus::InReview, 'submitted',
            extra: ['submitted_by' => $actor->id]);
    }

    /**
     * Starts a revision of an approved or published statement. The last approved PDF keeps
     * being distributed until a new version is approved and published, which supersedes it.
     */
    public function revise(CapabilityStatement $s, User $actor): void
    {
        $this->authorise($actor, Permission::CapabilitiesGenerate);
        $this->transition($s, [StatementStatus::Approved, StatementStatus::Published], StatementStatus::Draft, 'revision_started',
            'Revision started; the last approved version remains in use until a new one is published.');
    }

    public function returnForRevision(CapabilityStatement $s, User $actor, string $note): void
    {
        $this->authorise($actor, Permission::CapabilitiesApprove);
        $this->transition($s, [StatementStatus::InReview], StatementStatus::Draft, 'returned', $note);
    }

    /**
     * Approves the statement: freezes the snapshot, renders the final PDF without a watermark and
     * stores it as a new immutable version of the statement's library document (created as
     * needed, with the statement's chosen visibility). The document version is approved here and
     * published by publish().
     */
    public function approve(CapabilityStatement $s, User $actor): CapabilityStatementVersion
    {
        $this->authorise($actor, Permission::CapabilitiesApprove);
        if ($s->status !== StatementStatus::InReview) {
            throw ValidationException::withMessages(['status' => 'Only statements in review can be approved.']);
        }
        // Four-eyes (Sprint 5 §3.6): the last content editor and the submitter are the authors.
        $selfNote = app(ApprovalPolicies::class)->checkApproval(ApprovalDomain::CapabilityStatements, $actor, [$s->updated_by, $s->submitted_by]);
        $number = (int) $s->versions()->max('version_number') + 1;
        $label = $number.'.0';
        $gathered = $this->gather($s, $label);
        if ($gathered['blockers'] !== []) {
            throw ValidationException::withMessages(['approval' => $gathered['blockers']]);
        }
        $snapshot = $gathered['snapshot'];
        $issueDate = now()->format('j F Y');
        $snapshot['issue_date'] = $issueDate;
        $pdf = $this->render($snapshot, $issueDate);

        $version = null;
        self::$depth++;
        try {
            DB::transaction(function () use ($s, $actor, $number, $label, $snapshot, $pdf, $selfNote, &$version) {
                $document = $this->libraryDocument($s) ?? $this->createLibraryDocument($s);
                $docVersion = $this->storage->storeGenerated($document, $pdf, [
                    'version_label' => $label,
                    'issue_date' => today(),
                    'review_date' => today()->addMonths(6),
                    'change_summary' => "Generated from approved data for capability statement \"{$s->title}\" (template: {$s->template->name}).",
                ], $actor);
                DocumentWorkflow::withSystemAuthority(function () use ($docVersion, $actor, $selfNote) {
                    $this->documents->submit($docVersion, $actor, 'Generated capability statement');
                    $this->documents->approve($docVersion, $actor, ApprovalPolicies::joinNotes(['Approved with the capability statement.', $selfNote]));
                });

                $json = json_encode($snapshot, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}';
                $version = new CapabilityStatementVersion;
                $version->forceFill([
                    'capability_statement_id' => $s->id,
                    'version_number' => $number,
                    'version_label' => $label,
                    'source_snapshot' => $snapshot,
                    'snapshot_sha256' => hash('sha256', $json),
                    'procurement_document_version_id' => $docVersion->id,
                    'generated_by' => $actor->id,
                ])->save();

                $s->forceFill(['status' => StatementStatus::Approved, 'review_reason' => null, 'flagged_at' => null, 'procurement_document_id' => $document->id])->save();
            });
        } finally {
            self::$depth--;
        }
        app(AuditLogger::class)->record('capability_statement.approved', $s, ApprovalPolicies::joinNotes(["Version {$label} generated and approved.", $selfNote]));

        return $version;
    }

    public function publish(CapabilityStatement $s, User $actor): void
    {
        $this->authorise($actor, Permission::CapabilitiesPublish);
        if ($s->status !== StatementStatus::Approved) {
            throw ValidationException::withMessages(['status' => 'Approve the statement before publishing it.']);
        }
        $latest = $s->versions()->with('documentVersion')->first();
        $docVersion = $latest?->documentVersion;
        if ($docVersion === null || $docVersion->status !== VersionStatus::Approved) {
            throw ValidationException::withMessages(['status' => 'There is no approved generated version to publish.']);
        }
        $blockers = $this->integrityProblems($latest);
        if ($blockers !== []) {
            throw ValidationException::withMessages(['publication' => ['Source data changed since approval:', ...$blockers]]);
        }
        app(ApprovalPolicies::class)->checkPublication(ApprovalDomain::CapabilityStatements, $actor, $latest->generated_by);
        self::$depth++;
        try {
            DB::transaction(function () use ($s, $actor, $docVersion) {
                $document = $docVersion->document;
                $document->forceFill(['visibility' => $s->library_visibility, 'withdrawn_at' => null, 'withdrawn_by' => null, 'withdrawal_reason' => null])->save();
                DocumentWorkflow::withSystemAuthority(fn () => $this->documents->publish($docVersion, $actor, 'Published with the capability statement'));
                $s->forceFill(['status' => StatementStatus::Published])->save();
            });
        } finally {
            self::$depth--;
        }
    }

    public function withdraw(CapabilityStatement $s, User $actor, string $reason): void
    {
        $this->authorise($actor, Permission::CapabilitiesPublish);
        if (! in_array($s->status, [StatementStatus::Published, StatementStatus::Approved, StatementStatus::NeedsReview], true)) {
            throw ValidationException::withMessages(['status' => 'Only approved or published statements can be withdrawn.']);
        }
        self::$depth++;
        try {
            DB::transaction(function () use ($s, $actor, $reason) {
                $this->stopDistribution($s, $reason, $actor);
                $s->forceFill(['status' => StatementStatus::Withdrawn, 'review_reason' => $reason])->save();
            });
        } finally {
            self::$depth--;
        }
    }

    /**
     * Checks every approved or published statement against current data (spec §24). When a
     * claim it contains has been withdrawn, unpublished or has expired, the statement is flagged
     * Needs review and its PDF stops being distributed. Idempotent; run on a schedule and after
     * relevant changes.
     *
     * @return int number of statements flagged
     */
    public function checkIntegrity(): int
    {
        $flagged = 0;
        CapabilityStatement::query()->whereIn('status', [StatementStatus::Approved, StatementStatus::Published])->get()
            ->each(function (CapabilityStatement $s) use (&$flagged) {
                $latest = $s->versions()->first();
                if ($latest === null) {
                    return;
                }
                $problems = $this->integrityProblems($latest);
                if ($problems === []) {
                    return;
                }
                self::$depth++;
                try {
                    DB::transaction(function () use ($s, $problems) {
                        $reason = implode(' ', $problems);
                        $this->stopDistribution($s, 'Source data changed: '.$reason, null);
                        $s->forceFill(['status' => StatementStatus::NeedsReview, 'review_reason' => Str::limit($reason, 990), 'flagged_at' => now()])->save();
                    });
                } finally {
                    self::$depth--;
                }
                app(AuditLogger::class)->record('capability_statement.flagged', $s, 'Flagged for review: a source claim is no longer approved');
                $flagged++;
            });

        return $flagged;
    }

    /** @return list<string> claims in an approved snapshot that are no longer approved and public */
    public function integrityProblems(CapabilityStatementVersion $version): array
    {
        $snap = $version->source_snapshot;
        $groups = $this->settings->get()['groups'];
        $problems = [];

        foreach (['legal_name' => 'legal', 'company_number' => 'legal', 'registered_office' => 'legal', 'company_type' => 'legal',
            'trading_name' => 'legal', 'description' => 'company', 'country_of_incorporation' => 'company', 'website' => 'company'] as $key => $group) {
            if (isset($snap['company'][$key]) && ($groups[$group][$key] ?? null) !== $snap['company'][$key]) {
                $problems[] = "Company fact \"{$key}\" changed or is no longer published.";
            }
        }
        if (isset($snap['contact']['email']) && ! in_array($snap['contact']['email'], [$groups['contact']['procurement_email'] ?? null, $groups['contact']['general_email'] ?? null], true)) {
            $problems[] = 'The contact address changed or is no longer published.';
        }
        $publishedServices = Service::query()->published()->pluck('title')->all();
        foreach ($snap['services'] ?? [] as $svc) {
            if (! in_array($svc['title'], $publishedServices, true)) {
                $problems[] = "Service \"{$svc['title']}\" is no longer published.";
            }
        }
        $publishedIndustries = Industry::query()->published()->pluck('title')->all();
        foreach ($snap['industries'] ?? [] as $ind) {
            if (! in_array($ind['title'], $publishedIndustries, true)) {
                $problems[] = "Industry \"{$ind['title']}\" is no longer published.";
            }
        }
        foreach ($snap['projects'] ?? [] as $p) {
            $slug = Project::query()->where('title', $p['title'])->value('slug');
            if ($slug === null || $this->portfolio->project($slug) === null) {
                $problems[] = "Project \"{$p['title']}\" is no longer published.";
            }
        }
        foreach ($snap['credentials'] ?? [] as $c) {
            if (! SupplierCredential::query()->publiclyListed()->where('name', $c['name'])->where('issuer', $c['issuer'])->exists()) {
                $problems[] = "Credential \"{$c['name']}\" is no longer verified and current.";
            }
        }

        return $problems;
    }

    private function stopDistribution(CapabilityStatement $s, string $reason, ?User $actor): void
    {
        $document = $this->libraryDocument($s);
        if ($document === null) {
            return;
        }
        $live = $document->versions()->whereIn('status', [VersionStatus::Published, VersionStatus::Approved])->get();
        foreach ($live as $v) {
            DocumentWorkflow::withSystemAuthority(fn () => $this->documents->withdraw($v, $actor, Str::limit($reason, 590)));
        }
    }

    /** The statement's library document, read fresh: a relation cached as null before the first approval must not create a second document. */
    private function libraryDocument(CapabilityStatement $s): ?ProcurementDocument
    {
        $id = CapabilityStatement::query()->whereKey($s->id)->value('procurement_document_id');

        return $id === null ? null : ProcurementDocument::query()->find($id);
    }

    private function createLibraryDocument(CapabilityStatement $s): ProcurementDocument
    {
        $document = new ProcurementDocument;
        $document->forceFill([
            'title' => $s->title,
            'slug' => $this->uniqueSlug($s->slug),
            'description' => Str::limit((string) ($s->intended_audience ?: $s->template->audience), 590),
            'category' => in_array($s->template->key, ['software-engineering', 'cloud-devops', 'cybersecurity'], true) ? DocumentCategory::Technical : DocumentCategory::Corporate,
            'visibility' => DocumentVisibility::Internal,
            'is_fixture' => (bool) $s->is_fixture,
        ])->save();

        return $document;
    }

    private function uniqueSlug(string $base): string
    {
        $slug = $base;
        $i = 2;
        while (ProcurementDocument::query()->where('slug', $slug)->exists()) {
            $slug = $base.'-'.$i++;
        }

        return $slug;
    }

    /** @param list<StatementStatus> $from */
    /** @param array<string,mixed> $extra */
    private function transition(CapabilityStatement $s, array $from, StatementStatus $to, string $action, ?string $note = null, array $extra = []): void
    {
        if (! in_array($s->status, $from, true)) {
            throw ValidationException::withMessages(['status' => "This action isn't available while the statement is ".$s->status->label().'.']);
        }
        self::$depth++;
        try {
            $s->forceFill(['status' => $to, 'review_reason' => $note ?? $s->review_reason, ...$extra])->save();
        } finally {
            self::$depth--;
        }
        app(AuditLogger::class)->record("capability_statement.{$action}", $s, $note);
    }

    private function authorise(User $actor, Permission $permission): void
    {
        if (! $actor->canDo($permission)) {
            throw new AuthorizationException('You are not permitted to perform this action.');
        }
    }
}

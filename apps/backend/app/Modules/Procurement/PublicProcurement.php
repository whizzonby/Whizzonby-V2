<?php

namespace App\Modules\Procurement;

use App\Modules\Content\Jobs\RevalidateFrontend;
use App\Modules\Content\PublicContent;
use App\Modules\Content\PublicNavigation;
use App\Modules\Portfolio\Models\Industry;
use App\Modules\Portfolio\PublicPortfolio;
use App\Modules\Procurement\Enums\DocumentVisibility;
use App\Modules\Procurement\Enums\EngagementModel;
use App\Modules\Procurement\Models\CapabilityStatement;
use App\Modules\Procurement\Models\ComplianceTopic;
use App\Modules\Procurement\Models\DocumentVersion;
use App\Modules\Procurement\Models\InsurancePolicy;
use App\Modules\Procurement\Models\ProcurementDocument;
use App\Modules\Procurement\Models\SupplierCredential;
use App\Modules\Procurement\Models\SupplierRegistration;
use App\Modules\Settings\PublicSettings;
use Illuminate\Support\Facades\Cache;

/**
 * Read model for the public procurement centre (spec §7–§17, §37).
 *
 * Every payload is built from an explicit allowlist of fields. It never contains opportunities,
 * private identifiers, policy references, storage paths, approval notes, evidence, administrator
 * identities, tokens or unapproved documents. Every rule is enforced here, server-side:
 * - Company facts come from Company Settings and only when verified and public (one source of truth).
 * - Registrations, credentials and insurance appear only when verified, current and approved for disclosure.
 * - Documents appear only with a published, unexpired, security-cleared version, and only when public or on request.
 *
 * Cached under a key that changes with both procurement and website content.
 */
class PublicProcurement
{
    private const VERSION_KEY = 'public-procurement:version';

    private const TTL_MINUTES = 10;

    public function __construct(
        private readonly PublicSettings $settings,
        private readonly PublicContent $content,
        private readonly PublicPortfolio $portfolio,
    ) {}

    /** Invalidates every cached procurement payload and asks the website to refresh. */
    public static function bump(): void
    {
        Cache::forever(self::VERSION_KEY, (int) Cache::get(self::VERSION_KEY, 1) + 1);
        // Navigation hides procurement pages that have no content, so it depends on this data too.
        PublicNavigation::forget();
        RevalidateFrontend::tags('procurement', 'site-navigation');
    }

    private function key(string $suffix): string
    {
        return PublicContent::versionedKey('procurement:v'.Cache::get(self::VERSION_KEY, 1).':'.$suffix);
    }

    /** @return array<string,mixed> */
    public function overview(): array
    {
        return Cache::remember($this->key('overview'), now()->addMinutes(self::TTL_MINUTES), function () {
            $profile = $this->profile();
            $documents = $this->documents();
            $statement = collect($documents)->first(fn (array $d) => $d['is_capability_statement'] && $d['category']['value'] === 'corporate')
                ?? collect($documents)->first(fn (array $d) => $d['is_capability_statement']);

            return [
                'sections' => [
                    'supplier_profile' => $profile['available'],
                    'capabilities' => $this->content->services() !== [],
                    'documents' => $documents !== [],
                    'compliance' => $this->compliance()['available'],
                    'document_request' => collect($documents)->contains(fn (array $d) => $d['access'] === 'request'),
                ],
                'capability_statement' => $statement,
                'services' => array_map(fn (array $s) => ['title' => $s['title'], 'slug' => $s['slug'], 'summary' => $s['summary']], $this->content->services()),
                'industries' => array_map(fn (array $i) => ['title' => $i['title'], 'slug' => $i['slug']], $this->portfolio->industries()),
                'projects' => $this->portfolio->featuredProjects(3),
                'procurement_contact' => $profile['contact']['procurement_email'] ?? $profile['contact']['general_email'] ?? null,
            ];
        });
    }

    /** @return array<string,mixed> */
    public function profile(): array
    {
        return Cache::remember($this->key('profile'), now()->addMinutes(self::TTL_MINUTES), function () {
            $groups = $this->settings->get()['groups'];
            $legal = $groups['legal'] ?? [];
            $company = $groups['company'] ?? [];
            $contact = $groups['contact'] ?? [];

            $number = $legal['company_number'] ?? null;
            $ukCompany = is_string($number) && preg_match('/^[A-Z0-9]{8}$/', strtoupper($number))
                && in_array(strtolower((string) ($company['country_of_incorporation'] ?? '')), ['united kingdom', 'uk', 'england and wales', 'scotland', 'northern ireland', 'england', 'wales'], true);

            $corporate = array_filter([
                'legal_name' => $legal['legal_name'] ?? null,
                'trading_name' => $legal['trading_name'] ?? null,
                'company_type' => $legal['company_type'] ?? null,
                'company_number' => $number,
                'company_number_url' => $ukCompany ? 'https://find-and-update.company-information.service.gov.uk/company/'.rawurlencode(strtoupper($number)) : null,
                'country_of_incorporation' => $company['country_of_incorporation'] ?? null,
                'registered_office' => $legal['registered_office'] ?? null,
                'vat_number' => $legal['vat_number'] ?? null,
                'ico_registration' => $legal['ico_registration'] ?? null,
                'website' => $company['website'] ?? null,
            ], fn ($v) => filled($v));

            $contactOut = array_filter([
                'procurement_contact' => $contact['procurement_contact'] ?? null,
                'procurement_email' => $contact['procurement_email'] ?? null,
                'general_email' => $contact['general_email'] ?? null,
                'phone' => $contact['phone'] ?? null,
            ], fn ($v) => filled($v));

            return [
                // The profile is only offered once the registered legal name is verified and public.
                'available' => isset($corporate['legal_name']),
                'corporate' => $corporate,
                'contact' => $contactOut,
                'description' => $company['description'] ?? null,
                'intended_markets' => $company['intended_markets'] ?? null,
                'capabilities' => array_map(fn (array $s) => ['title' => $s['title'], 'slug' => $s['slug'], 'summary' => $s['summary']], $this->content->services()),
                'engagement_models' => $this->engagementModels(),
                'registrations' => $this->registrations(),
                'credentials' => $this->credentials(),
                'insurance' => $this->insurance(),
                'projects' => $this->portfolio->featuredProjects(6),
            ];
        });
    }

    /** @return list<array<string,mixed>> */
    public function capabilities(): array
    {
        return Cache::remember($this->key('capabilities'), now()->addMinutes(self::TTL_MINUTES), function () {
            $out = [];
            foreach ($this->content->services() as $summary) {
                $detail = $this->content->service($summary['slug']);
                if ($detail === null) {
                    continue;
                }
                $industries = Industry::query()->published()
                    ->whereHas('services', fn ($q) => $q->where('slug', $summary['slug']))
                    ->orderBy('display_order')->get(['title', 'slug'])
                    ->map(fn (Industry $i) => ['title' => $i->title, 'slug' => $i->slug])->values()->all();
                $out[] = [
                    'title' => $detail['title'],
                    'slug' => $detail['slug'],
                    'href' => '/services/'.$detail['slug'],
                    'summary' => $detail['summary'],
                    'capabilities' => array_values(array_map(fn ($c) => is_array($c) ? (string) ($c['title'] ?? '') : (string) $c, $detail['capabilities'])),
                    'deliverables' => array_values($detail['deliverables']),
                    'technologies' => array_values($detail['technologies']),
                    'engagement_models' => array_values(array_map(fn ($m) => is_array($m) ? (string) ($m['title'] ?? '') : (string) $m, $detail['engagement_models'])),
                    'industries' => $industries,
                    'projects' => array_map(fn (array $p) => ['title' => $p['title'], 'href' => $p['href'], 'summary' => $p['summary']],
                        $this->portfolio->projectsForService($detail['slug'])),
                ];
            }

            return $out;
        });
    }

    /** @return list<array<string,mixed>> */
    public function documents(): array
    {
        return Cache::remember($this->key('documents'), now()->addMinutes(self::TTL_MINUTES), function () {
            $statementDocIds = CapabilityStatement::query()->whereNotNull('procurement_document_id')->pluck('procurement_document_id')->all();

            return ProcurementDocument::query()->listable()->with('publishedVersion.document')
                ->orderBy('category')->orderBy('display_order')->orderBy('title')->get()
                ->filter(fn (ProcurementDocument $d) => $d->publishedVersion !== null && $d->publishedVersion->isDistributable())
                ->map(fn (ProcurementDocument $d) => $this->documentSummary($d, $d->publishedVersion, in_array($d->id, $statementDocIds, true)))
                ->values()->all();
        });
    }

    /** @return array<string,mixed>|null */
    public function document(string $slug): ?array
    {
        return collect($this->documents())->firstWhere('slug', $slug);
    }

    /** The published version behind a public download, or null. Not cached: checked on every download. */
    public function downloadableVersion(string $slug): ?DocumentVersion
    {
        $doc = ProcurementDocument::query()->listable()->where('slug', $slug)
            ->where('visibility', DocumentVisibility::Public)->with('publishedVersion.document')->first();
        $v = $doc?->publishedVersion;

        return $v !== null && $v->isDistributable() ? $v : null;
    }

    /** A requestable ("available on request") document, or null. */
    public function requestableDocument(string $slug): ?ProcurementDocument
    {
        $doc = ProcurementDocument::query()->listable()->where('slug', $slug)
            ->where('visibility', DocumentVisibility::OnRequest)->with('publishedVersion.document')->first();

        return $doc?->publishedVersion?->isDistributable() ? $doc : null;
    }

    /** @return array<string,mixed> */
    public function compliance(): array
    {
        return Cache::remember($this->key('compliance'), now()->addMinutes(self::TTL_MINUTES), function () {
            $docs = collect($this->documents())->keyBy('slug');
            $topics = ComplianceTopic::query()->published()->with('document')->orderBy('display_order')->get()
                ->map(fn (ComplianceTopic $t) => [
                    'key' => $t->key,
                    'title' => $t->title,
                    'basis' => ['value' => $t->basis->value, 'label' => $t->basis->label()],
                    'summary' => $t->summary,
                    'body' => $t->body,
                    'document' => $t->document && $docs->has($t->document->slug) ? $docs->get($t->document->slug) : null,
                ])->values()->all();
            $credentials = $this->credentials();
            $insurance = $this->insurance();
            $registrations = $this->registrations();

            return [
                'available' => $topics !== [] || $credentials !== [] || $insurance !== [] || $registrations !== [],
                'topics' => $topics,
                'credentials' => $credentials,
                'insurance' => $insurance,
                'registrations' => $registrations,
                'policies' => $docs->filter(fn (array $d) => $d['category']['value'] === 'policy')->values()->all(),
            ];
        });
    }

    /** @return list<array{path:string,updated_at:?string}> */
    public function sitemapEntries(): array
    {
        $overview = $this->overview();
        $updated = now()->startOfDay()->toIso8601String();
        $paths = ['/procurement', '/procurement/tender-collaboration', '/procurement/enquiry'];
        if ($overview['sections']['capabilities']) {
            $paths[] = '/procurement/capabilities';
        }
        if ($overview['sections']['supplier_profile']) {
            $paths[] = '/procurement/supplier-profile';
        }
        if ($overview['sections']['documents']) {
            $paths[] = '/procurement/documents';
        }
        if ($overview['sections']['compliance']) {
            $paths[] = '/procurement/compliance';
        }

        return array_map(fn (string $p) => ['path' => $p, 'updated_at' => $updated], $paths);
    }

    /** @return list<array<string,mixed>> */
    private function registrations(): array
    {
        return SupplierRegistration::query()->publiclyListed()->orderBy('platform_name')->get()
            ->map(fn (SupplierRegistration $r) => array_filter([
                'platform' => $r->platform_name,
                'jurisdiction' => $r->jurisdiction,
                'registration_type' => $r->registration_type,
                'identifier' => $r->show_identifier ? $r->supplier_identifier : null,
                'registered_on' => $r->registration_date?->toDateString(),
                'official_url' => $this->safeUrl($r->official_url),
            ], fn ($v) => $v !== null))->values()->all();
    }

    /** @return list<array<string,mixed>> */
    private function credentials(): array
    {
        return SupplierCredential::query()->publiclyListed()->orderBy('name')->get()
            ->map(fn (SupplierCredential $c) => array_filter([
                'name' => $c->name,
                'issuer' => $c->issuer,
                'type' => $c->credential_type->label(),
                'scope' => $c->scope,
                'issued_on' => $c->issue_date?->toDateString(),
                'expires_on' => $c->expiry_date?->toDateString(),
                'verification_url' => $this->safeUrl($c->verification_url),
            ], fn ($v) => $v !== null))->values()->all();
    }

    /** @return list<array<string,mixed>> */
    private function insurance(): array
    {
        return InsurancePolicy::query()->publiclyListed()->orderBy('insurance_type')->get()
            ->map(fn (InsurancePolicy $p) => array_filter([
                'type' => $p->insurance_type->label(),
                'provider' => $p->provider,
                'coverage' => $p->disclose_amount && $p->coverage_amount !== null && $p->currency
                    ? $p->currency.' '.number_format((float) $p->coverage_amount, 0) : null,
                'territorial_scope' => $p->territorial_scope,
                'valid_until' => $p->expiry_date?->toDateString(),
            ], fn ($v) => $v !== null))->values()->all();
    }

    /** @return list<array{value:string,label:string}> */
    private function engagementModels(): array
    {
        $models = array_filter(EngagementModel::cases(), fn (EngagementModel $m) => $m !== EngagementModel::NotSure);

        return array_map(fn (EngagementModel $m) => ['value' => $m->value, 'label' => $m->label()], $models);
    }

    /** @return array<string,mixed> */
    private function documentSummary(ProcurementDocument $d, DocumentVersion $v, bool $isStatement): array
    {
        $public = $d->visibility === DocumentVisibility::Public;

        return [
            'title' => $d->title,
            'slug' => $d->slug,
            'description' => $d->description,
            'category' => ['value' => $d->category->value, 'label' => $d->category->label()],
            'access' => $public ? 'download' : 'request',
            'version' => $v->version_label,
            'issue_date' => $v->issue_date?->toDateString(),
            'review_date' => $v->review_date?->toDateString(),
            'expiry_date' => $v->expiry_date?->toDateString(),
            'file_type' => $v->fileType(),
            'size_bytes' => $v->size_bytes,
            'page_count' => $v->page_count,
            'download_path' => $public ? '/procurement/documents/'.$d->slug.'/download' : null,
            'is_capability_statement' => $isStatement,
        ];
    }

    private function safeUrl(?string $url): ?string
    {
        return is_string($url) && str_starts_with($url, 'https://') && filter_var($url, FILTER_VALIDATE_URL) ? $url : null;
    }
}

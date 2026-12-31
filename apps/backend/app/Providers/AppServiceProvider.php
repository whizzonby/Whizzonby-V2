<?php

namespace App\Providers;

use App\Filament\Support\PortableFont;
use App\Http\Middleware\ResolveClientIp;
use App\Modules\Audit\Listeners\RecordSecurityEvents;
use App\Modules\Audit\Models\AuditLog;
use App\Modules\Audit\Policies\AuditLogPolicy;
use App\Modules\BusinessDevelopment\CrmNotifications;
use App\Modules\BusinessDevelopment\Events\MarketingSuppressed;
use App\Modules\BusinessDevelopment\Listeners\SyncNewsletterConsent;
use App\Modules\BusinessDevelopment\Models as Bd;
use App\Modules\BusinessDevelopment\Policies as BdPolicy;
use App\Modules\BusinessDevelopment\RecordReferences;
use App\Modules\Commercial\Models as Com;
use App\Modules\Commercial\Policies as ComPolicy;
use App\Modules\Content\Jobs\RevalidateFrontend;
use App\Modules\Content\Models\MediaAsset;
use App\Modules\Content\Models\NavigationItem;
use App\Modules\Content\Models\Page;
use App\Modules\Content\Models\SeoMetadata;
use App\Modules\Content\Models\Service;
use App\Modules\Content\Policies\MediaAssetPolicy;
use App\Modules\Content\Policies\NavigationItemPolicy;
use App\Modules\Content\Policies\PagePolicy;
use App\Modules\Content\Policies\ServicePolicy;
use App\Modules\Content\PublicContent;
use App\Modules\Content\PublicNavigation;
use App\Modules\Content\Routes\ContentRoutes;
use App\Modules\Content\Routes\PublicRoutes;
use App\Modules\Enquiries\Events\EnquiryReceived;
use App\Modules\Enquiries\Models\Enquiry;
use App\Modules\Enquiries\Models\EnquiryNote;
use App\Modules\Enquiries\Policies\EnquiryNotePolicy;
use App\Modules\Enquiries\Policies\EnquiryPolicy;
use App\Modules\Files\Scanning\ClamdScanner;
use App\Modules\Files\Scanning\ClamscanScanner;
use App\Modules\Files\Scanning\FileScanner;
use App\Modules\Files\Scanning\UnavailableScanner;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Policies\RolePolicy;
use App\Modules\Identity\Policies\UserPolicy;
use App\Modules\Insights\Events\ArticleSlugChanged;
use App\Modules\Insights\InsightsRoutes;
use App\Modules\Insights\Models\Article;
use App\Modules\Insights\Models\Author;
use App\Modules\Insights\Models\Topic;
use App\Modules\Marketing\Events\NewsletterConsentChanged;
use App\Modules\Marketing\Listeners\MarketingListeners;
use App\Modules\Marketing\Models\LandingPage;
use App\Modules\Marketing\PublicMarketing;
use App\Modules\Portfolio\Models\CaseStudy;
use App\Modules\Portfolio\Models\Industry;
use App\Modules\Portfolio\Models\Product;
use App\Modules\Portfolio\Models\Project;
use App\Modules\Portfolio\Models\ProjectEvidence;
use App\Modules\Portfolio\Models\ProjectMedia;
use App\Modules\Portfolio\Models\Technology;
use App\Modules\Portfolio\Policies\IndustryPolicy;
use App\Modules\Portfolio\Policies\PortfolioRecordPolicy;
use App\Modules\Portfolio\Policies\ProjectEvidencePolicy;
use App\Modules\Portfolio\Policies\TechnologyPolicy;
use App\Modules\Portfolio\PortfolioRoutes;
use App\Modules\Procurement\Models as Proc;
use App\Modules\Procurement\Policies as ProcPolicy;
use App\Modules\Procurement\ProcurementEvents;
use App\Modules\Seo\Listeners\RecordContentMove;
use App\Modules\Seo\Models\Redirect;
use App\Modules\Seo\SeoRoutes;
use App\Modules\Settings\Models\SiteSetting;
use App\Modules\Settings\Models\SocialLink;
use App\Modules\Settings\Policies\SettingsPolicy;
use App\Modules\Settings\PublicSettings;
use Filament\Support\Facades\FilamentAsset;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Spatie\Permission\Models\Role;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Admin record URLs use integer keys. Anything else (e.g. "/enquiries/create" on a
        // view-only resource) is a 404, never a database cast error. Registered here, before
        // Filament defines its routes.
        Route::pattern('record', '[0-9]+');

        // Sprint 5: malware scanning (ADR-039). Without a configured scanner nothing is released
        // from quarantine automatically.
        $this->app->bind(FileScanner::class, fn () => match (config('whizzonby.files.scanner')) {
            'clamd' => new ClamdScanner((string) config('whizzonby.files.clamd_address'), (int) config('whizzonby.files.timeout')),
            'clamscan' => new ClamscanScanner((string) config('whizzonby.files.clamscan_binary'), max(60, (int) config('whizzonby.files.timeout'))),
            default => new UnavailableScanner,
        });
    }

    public function boot(): void
    {
        // Catch lazy loading, silently discarded attributes and missing attributes during development.
        Model::shouldBeStrict(! $this->app->isProduction());

        // Public route manifest providers (ADR-046).
        PublicRoutes::register(ContentRoutes::class);
        PublicRoutes::register(PortfolioRoutes::class);
        PublicRoutes::register(InsightsRoutes::class);
        PublicRoutes::register(SeoRoutes::class);
        PublicRoutes::register(PublicMarketing::class);
        Event::listen(ArticleSlugChanged::class, RecordContentMove::class);

        if ($this->app->isProduction()) {
            URL::forceScheme('https');
        }

        // The breached-password check (Have I Been Pwned k-anonymity API) only runs in production,
        // so local development and CI don't depend on that external service.
        Password::defaults(function () {
            $rule = Password::min(12)->letters()->mixedCase()->numbers()->symbols();

            return $this->app->isProduction() ? $rule->uncompromised(3) : $rule;
        });

        $this->registerPolicies();
        $this->registerRateLimiters();
        $this->registerCacheInvalidation();

        Event::subscribe(RecordSecurityEvents::class);
        ProcurementEvents::register();

        // Sprint 5: new enquiries notify staff through the notification centre (no Enquiries → CRM dependency).
        Event::listen(EnquiryReceived::class, fn (EnquiryReceived $e) => app(CrmNotifications::class)->enquiryReceived($e->enquiry));

        // Sprint 6: marketing consent, suppression and conversions across modules (ADR-049, ADR-050).
        Event::listen(EnquiryReceived::class, [MarketingListeners::class, 'enquiryReceived']);
        Event::listen(MarketingSuppressed::class, [MarketingListeners::class, 'suppressed']);
        Event::listen(NewsletterConsentChanged::class, SyncNewsletterConsent::class);
        // Commercial tables that point at organisations and contacts, so merges move them too.
        foreach (['proposals', 'quotations', 'contracts', 'commercial_documents'] as $table) {
            RecordReferences::register('organisation', $table, 'organisation_id');
        }
        foreach (['proposals', 'quotations', 'contracts'] as $table) {
            RecordReferences::register('contact', $table, 'contact_id');
        }

        // Windows-only Filament font URL bug (Sprint 4 §3.5): see PortableFont.
        if (DIRECTORY_SEPARATOR === '\\') {
            $this->app->booted(fn () => PortableFont::install(FilamentAsset::getFacadeRoot()));
        }
    }

    private function registerPolicies(): void
    {
        Gate::policy(User::class, UserPolicy::class);
        Gate::policy(Role::class, RolePolicy::class);
        Gate::policy(Page::class, PagePolicy::class);
        Gate::policy(NavigationItem::class, NavigationItemPolicy::class);
        Gate::policy(AuditLog::class, AuditLogPolicy::class);
        Gate::policy(SiteSetting::class, SettingsPolicy::class);
        Gate::policy(Service::class, ServicePolicy::class);
        Gate::policy(MediaAsset::class, MediaAssetPolicy::class);
        Gate::policy(Enquiry::class, EnquiryPolicy::class);
        Gate::policy(EnquiryNote::class, EnquiryNotePolicy::class);
        Gate::policy(Project::class, PortfolioRecordPolicy::class);
        Gate::policy(CaseStudy::class, PortfolioRecordPolicy::class);
        Gate::policy(Product::class, PortfolioRecordPolicy::class);
        Gate::policy(ProjectEvidence::class, ProjectEvidencePolicy::class);
        Gate::policy(Technology::class, TechnologyPolicy::class);
        Gate::policy(Industry::class, IndustryPolicy::class);

        // Sprint 4: procurement.
        Gate::policy(Proc\ProcurementDocument::class, ProcPolicy\DocumentPolicy::class);
        Gate::policy(Proc\DocumentVersion::class, ProcPolicy\DocumentPolicy::class);
        Gate::policy(Proc\DocumentRequest::class, ProcPolicy\DocumentRequestPolicy::class);
        Gate::policy(Proc\AccessGrant::class, ProcPolicy\DocumentRequestPolicy::class);
        foreach ([Proc\SupplierRegistration::class, Proc\SupplierCredential::class, Proc\InsurancePolicy::class,
            Proc\ReadinessRequirement::class, Proc\ComplianceTopic::class] as $model) {
            Gate::policy($model, ProcPolicy\SupplierRecordPolicy::class);
        }
        foreach ([Proc\Opportunity::class, Proc\QualificationCheck::class, Proc\OpportunityRequirement::class, Proc\Deadline::class] as $model) {
            Gate::policy($model, ProcPolicy\OpportunityPolicy::class);
        }
        Gate::policy(Proc\CapabilityStatement::class, ProcPolicy\CapabilityStatementPolicy::class);
        Gate::policy(Proc\CapabilityStatementTemplate::class, ProcPolicy\CapabilityStatementPolicy::class);

        // Sprint 5: CRM and commercial records (server-side, per model).
        Gate::policy(Bd\Organisation::class, BdPolicy\OrganisationPolicy::class);
        Gate::policy(Bd\Contact::class, BdPolicy\ContactPolicy::class);
        Gate::policy(Bd\Lead::class, BdPolicy\LeadPolicy::class);
        Gate::policy(Bd\CommercialOpportunity::class, BdPolicy\CommercialOpportunityPolicy::class);
        Gate::policy(Bd\QualificationItem::class, BdPolicy\CommercialOpportunityPolicy::class);
        Gate::policy(Bd\Activity::class, BdPolicy\ActivityPolicy::class);
        Gate::policy(Bd\CrmTask::class, BdPolicy\CrmTaskPolicy::class);
        Gate::policy(Bd\Communication::class, BdPolicy\CommunicationPolicy::class);
        Gate::policy(Bd\CommunicationTemplate::class, BdPolicy\CommunicationTemplatePolicy::class);
        Gate::policy(Bd\Partnership::class, BdPolicy\PartnershipPolicy::class);
        Gate::policy(Com\Proposal::class, ComPolicy\ProposalPolicy::class);
        Gate::policy(Com\Quotation::class, ComPolicy\QuotationPolicy::class);
        Gate::policy(Com\Contract::class, ComPolicy\ContractPolicy::class);
        Gate::policy(Com\ContractMilestone::class, ComPolicy\ContractPolicy::class);
        Gate::policy(Com\CommercialDocument::class, ComPolicy\CommercialDocumentPolicy::class);
        Gate::policy(Com\TaxRate::class, ComPolicy\TaxRatePolicy::class);
    }

    private function registerRateLimiters(): void
    {
        $clientKey = fn (Request $request) => ResolveClientIp::hash(ResolveClientIp::fromRequest($request));

        RateLimiter::for('public-api', fn (Request $request) => Limit::perMinute(config('whizzonby.rate_limits.public_api_per_minute'))
            ->by($clientKey($request)));

        // Sprint 6: newsletter sign-ups, token pages and analytics beacons (keyed by a hash, never the raw IP).
        RateLimiter::for('newsletter', fn (Request $request) => [
            Limit::perHour(5)->by('nl-h|'.$clientKey($request)),
            Limit::perDay(20)->by('nl-d|'.$clientKey($request)),
        ]);
        RateLimiter::for('newsletter-token', fn (Request $request) => Limit::perMinute(30)->by('nlt|'.$clientKey($request)));
        RateLimiter::for('analytics', fn (Request $request) => Limit::perMinute(120)->by('an|'.$clientKey($request)));

        // Enquiries: a short-term and a daily limit per visitor (keyed by a hash, never the raw IP).
        RateLimiter::for('enquiries', fn (Request $request) => [
            Limit::perHour(config('whizzonby.enquiries.per_ip_per_hour'))->by('enq-h|'.$clientKey($request)),
            Limit::perDay(config('whizzonby.enquiries.per_ip_per_day'))->by('enq-d|'.$clientKey($request)),
        ]);

        // Sprint 4: restricted document requests, and redemption of access links (code guessing is
        // also limited per grant by AccessService).
        RateLimiter::for('document-requests', fn (Request $request) => [
            Limit::perHour(config('whizzonby.procurement.requests.per_ip_per_hour'))->by('docreq-h|'.$clientKey($request)),
            Limit::perDay(config('whizzonby.procurement.requests.per_ip_per_day'))->by('docreq-d|'.$clientKey($request)),
        ]);
        RateLimiter::for('procurement-access', fn (Request $request) => Limit::perMinute(config('whizzonby.procurement.access.per_ip_per_minute'))
            ->by('access|'.$clientKey($request)));
    }

    /**
     * Public payloads are cached. Any change to their source data clears the API cache straight
     * away and asks the Next.js server to revalidate the matching cache tags.
     */
    private function registerCacheInvalidation(): void
    {
        $settingsChanged = function () {
            PublicSettings::forget();
            RevalidateFrontend::tags('site-settings');
        };
        $navigationChanged = function () {
            PublicNavigation::forget();
            RevalidateFrontend::tags('site-navigation');
        };
        $contentChanged = function () {
            PublicContent::bump();
            PublicNavigation::forget();
            RevalidateFrontend::tags('site-content', 'site-navigation');
        };

        foreach ([SiteSetting::class, SocialLink::class] as $model) {
            $model::saved($settingsChanged);
            $model::deleted($settingsChanged);
        }
        // Sprint 6: editorial changes (drafts too: cheap, and publication state can change on any save).
        foreach ([Article::class, Author::class, Topic::class,
            Redirect::class, SeoMetadata::class,
            LandingPage::class] as $model) {
            $model::saved($contentChanged);
            $model::deleted($contentChanged);
        }
        NavigationItem::saved($navigationChanged);
        NavigationItem::deleted($navigationChanged);

        foreach ([Page::class, Service::class, MediaAsset::class, Project::class, CaseStudy::class, Product::class,
            ProjectMedia::class, Technology::class, Industry::class] as $model) {
            $model::saved($contentChanged);
            $model::deleted($contentChanged);
        }
        Page::restored($contentChanged);
    }
}

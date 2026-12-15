<?php

namespace App\Providers;

use App\Http\Middleware\ResolveClientIp;
use App\Modules\Audit\Listeners\RecordSecurityEvents;
use App\Modules\Audit\Models\AuditLog;
use App\Modules\Audit\Policies\AuditLogPolicy;
use App\Modules\Content\Jobs\RevalidateFrontend;
use App\Modules\Content\Models\MediaAsset;
use App\Modules\Content\Models\NavigationItem;
use App\Modules\Content\Models\Page;
use App\Modules\Content\Models\Service;
use App\Modules\Content\Policies\MediaAssetPolicy;
use App\Modules\Content\Policies\NavigationItemPolicy;
use App\Modules\Content\Policies\PagePolicy;
use App\Modules\Content\Policies\ServicePolicy;
use App\Modules\Content\PublicContent;
use App\Modules\Content\PublicNavigation;
use App\Modules\Enquiries\Models\Enquiry;
use App\Modules\Enquiries\Models\EnquiryNote;
use App\Modules\Enquiries\Policies\EnquiryNotePolicy;
use App\Modules\Enquiries\Policies\EnquiryPolicy;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Policies\RolePolicy;
use App\Modules\Identity\Policies\UserPolicy;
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
use App\Modules\Settings\Models\SiteSetting;
use App\Modules\Settings\Models\SocialLink;
use App\Modules\Settings\Policies\SettingsPolicy;
use App\Modules\Settings\PublicSettings;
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
    }

    public function boot(): void
    {
        // Catch lazy loading, silently discarded attributes and missing attributes during development.
        Model::shouldBeStrict(! $this->app->isProduction());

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
    }

    private function registerRateLimiters(): void
    {
        $clientKey = fn (Request $request) => ResolveClientIp::hash(ResolveClientIp::fromRequest($request));

        RateLimiter::for('public-api', fn (Request $request) => Limit::perMinute(config('whizzonby.rate_limits.public_api_per_minute'))
            ->by($clientKey($request)));

        // Enquiries: a short-term and a daily limit per visitor (keyed by a hash, never the raw IP).
        RateLimiter::for('enquiries', fn (Request $request) => [
            Limit::perHour(config('whizzonby.enquiries.per_ip_per_hour'))->by('enq-h|'.$clientKey($request)),
            Limit::perDay(config('whizzonby.enquiries.per_ip_per_day'))->by('enq-d|'.$clientKey($request)),
        ]);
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

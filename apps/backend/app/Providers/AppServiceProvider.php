<?php

namespace App\Providers;

use App\Modules\Audit\Listeners\RecordSecurityEvents;
use App\Modules\Audit\Models\AuditLog;
use App\Modules\Audit\Policies\AuditLogPolicy;
use App\Modules\Content\Models\NavigationItem;
use App\Modules\Content\Models\Page;
use App\Modules\Content\Policies\NavigationItemPolicy;
use App\Modules\Content\Policies\PagePolicy;
use App\Modules\Content\PublicNavigation;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Policies\RolePolicy;
use App\Modules\Identity\Policies\UserPolicy;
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
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Spatie\Permission\Models\Role;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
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
    }

    private function registerRateLimiters(): void
    {
        RateLimiter::for('public-api', fn (Request $request) => Limit::perMinute(config('whizzonby.rate_limits.public_api_per_minute'))
            ->by($request->ip()));
    }

    /** Public payloads are cached; any change to their source data clears the cache straight away. */
    private function registerCacheInvalidation(): void
    {
        foreach ([SiteSetting::class, SocialLink::class] as $model) {
            $model::saved(fn () => PublicSettings::forget());
            $model::deleted(fn () => PublicSettings::forget());
        }

        foreach ([NavigationItem::class, Page::class] as $model) {
            $model::saved(fn () => PublicNavigation::forget());
            $model::deleted(fn () => PublicNavigation::forget());
        }
        Page::restored(fn () => PublicNavigation::forget());
    }
}

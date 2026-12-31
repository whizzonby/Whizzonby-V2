<?php

namespace App\Providers\Filament;

use App\Filament\LocalAvatarProvider;
use App\Filament\Pages\Dashboard;
use App\Http\Controllers\AdminCommercialFileController;
use App\Http\Controllers\AdminMediaPreviewController;
use App\Http\Controllers\AdminProcurementFileController;
use App\Http\Middleware\EnsureAdminIsActive;
use Filament\Auth\MultiFactor\App\AppAuthentication;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\NavigationGroup;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\Support\Enums\Width;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;
use Illuminate\View\Middleware\ShareErrorsFromSession;

/**
 * Internal administration panel. Filament is used ONLY here; the public website is Next.js.
 *
 * Navigation groups are only registered when they contain implemented features. Future
 * groups (Business Development, Procurement, Portfolio, Marketing, Analytics, SEO) are
 * added by the sprint that builds them. See docs/architecture/MODULE_BOUNDARIES.md.
 */
class AdminPanelProvider extends PanelProvider
{
    /** Shade 600 = #235B80 (Corporate Blue), 900 = #10243A (Deep Navy). */
    private const CORPORATE_BLUE = [
        50 => '#eef4f8', 100 => '#d8e6ef', 200 => '#b3cddf', 300 => '#84adc8', 400 => '#4f86ab',
        500 => '#2e6c94', 600 => '#235b80', 700 => '#1b4a69', 800 => '#163c55', 900 => '#10243a', 950 => '#0a1828',
    ];

    /** Shade 600 = #176B60 (Deep Teal). */
    private const DEEP_TEAL = [
        50 => '#e7f3f0', 100 => '#c9e5de', 200 => '#9dcfc3', 300 => '#67b2a2', 400 => '#3a917f',
        500 => '#1f7a6b', 600 => '#176b60', 700 => '#12584e', 800 => '#0f473f', 900 => '#0b3530', 950 => '#07231f',
    ];

    public function panel(Panel $panel): Panel
    {
        // MFA is mandatory everywhere except a local machine that explicitly opts out.
        $requireMfa = app()->isLocal() ? (bool) config('whizzonby.admin.require_mfa') : true;

        return $panel
            ->default()
            ->id('admin')
            ->path(config('whizzonby.admin.path', 'admin'))
            ->login()
            ->passwordReset()
            ->profile(isSimple: false)
            ->multiFactorAuthentication(
                [AppAuthentication::make()->recoverable()->brandName('Whizzonby')],
                isRequired: $requireMfa,
            )
            ->brandName('Whizzonby Administration')
            ->brandLogo(asset('images/brand/whizzonby-logo-dark-text.png'))
            ->darkModeBrandLogo(asset('images/brand/whizzonby-logo-light-text.png'))
            ->brandLogoHeight('2rem')
            ->homeUrl(fn () => Dashboard::getUrl())
            // Explicit brand palettes. Color::hex() places a hue on a generic ramp, and its
            // shade 600 came out far lighter than Corporate Blue. Here 600 is the exact brand value.
            ->colors([
                'primary' => self::CORPORATE_BLUE,
                'gray' => Color::Slate,
                'success' => self::DEEP_TEAL,
                'warning' => Color::Amber,
                'danger' => Color::Red,
                'info' => self::CORPORATE_BLUE,
            ])
            ->defaultAvatarProvider(LocalAvatarProvider::class)
            ->maxContentWidth(Width::SevenExtraLarge)
            ->sidebarCollapsibleOnDesktop()
            ->unsavedChangesAlerts()
            ->databaseTransactions()
            ->databaseNotifications()
            ->databaseNotificationsPolling('60s')
            ->navigationGroups([
                NavigationGroup::make('Overview'),
                NavigationGroup::make('Business Development'),
                NavigationGroup::make('Commercial Management'),
                NavigationGroup::make('Procurement'),
                NavigationGroup::make('Partnerships'),
                NavigationGroup::make('Website Management'),
                NavigationGroup::make('Insights'),
                NavigationGroup::make('Marketing'),
                NavigationGroup::make('Analytics'),
                NavigationGroup::make('SEO'),
                NavigationGroup::make('Reports'),
                NavigationGroup::make('Administration')->collapsed(),
                NavigationGroup::make('Settings')->collapsed(),
            ])
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\Filament\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\Filament\Pages')
            ->pages([Dashboard::class])
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\Filament\Widgets')
            ->widgets([])
            ->middleware([
                DisableBladeIconComponents::class,
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                ShareErrorsFromSession::class,
                PreventRequestForgery::class,
                AuthenticateSession::class,
                SubstituteBindings::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                Authenticate::class,
                EnsureAdminIsActive::class,
            ])
            // Admin-only thumbnails of private and fixture images (Sprint 3).
            ->authenticatedRoutes(function () {
                Route::get('media-preview/{uuid}', AdminMediaPreviewController::class)
                    ->where('uuid', '[0-9a-f\-]{36}')->name('media-preview');
                // Sprint 4: procurement files (permission-checked in the controller).
                Route::get('procurement-files/version/{uuid}', [AdminProcurementFileController::class, 'version'])
                    ->where('uuid', '[0-9a-f\-]{36}')->name('procurement-files.version');
                Route::get('procurement-files/statement/{statement}/preview', [AdminProcurementFileController::class, 'statementPreview'])
                    ->whereNumber('statement')->name('procurement-files.statement-preview');
                Route::get('procurement-files/evidence/{type}/{id}', [AdminProcurementFileController::class, 'evidence'])
                    ->whereIn('type', ['registration', 'credential', 'insurance'])->whereNumber('id')->name('procurement-files.evidence');
                // Sprint 5: commercial documents and draft previews (permission-checked in the services).
                Route::get('commercial-files/version/{uuid}', [AdminCommercialFileController::class, 'version'])
                    ->where('uuid', '[0-9a-f\-]{36}')->name('commercial-files.version');
                Route::get('commercial-files/proposal/{proposal}/preview', [AdminCommercialFileController::class, 'proposalPreview'])
                    ->whereNumber('proposal')->name('commercial-files.proposal-preview');
                Route::get('commercial-files/quotation/{quotation}/preview', [AdminCommercialFileController::class, 'quotationPreview'])
                    ->whereNumber('quotation')->name('commercial-files.quotation-preview');
            });
    }
}

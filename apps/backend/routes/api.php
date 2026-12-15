<?php

use App\Http\Controllers\Api\V1\ContentController;
use App\Http\Controllers\Api\V1\EnquiryController;
use App\Http\Controllers\Api\V1\HealthController;
use App\Http\Controllers\Api\V1\PortfolioController;
use App\Http\Controllers\Api\V1\SiteController;
use App\Http\Middleware\ResolveClientIp;
use App\Http\Responses\ApiResponse;
use Illuminate\Support\Facades\Route;

/*
| Versioned public API, consumed server-to-server by the Next.js website. Read endpoints return
| only explicitly published data. The single write endpoint (enquiries) is validated, rate
| limited and spam-filtered. See docs/api/OPENAPI.yaml.
*/
Route::prefix('v1')->middleware(ResolveClientIp::class)->group(function () {
    Route::middleware('throttle:public-api')->group(function () {
        Route::get('health', HealthController::class)->name('api.v1.health');

        Route::prefix('site')->group(function () {
            Route::get('settings', [SiteController::class, 'settings'])->name('api.v1.site.settings');
            Route::get('navigation', [SiteController::class, 'navigation'])->name('api.v1.site.navigation');
            Route::get('security-contact', [ContentController::class, 'securityContact'])->name('api.v1.site.security-contact');
            Route::get('sitemap', [ContentController::class, 'sitemap'])->name('api.v1.site.sitemap');
        });

        Route::get('services', [ContentController::class, 'services'])->name('api.v1.services.index');
        Route::get('services/{slug}', [ContentController::class, 'service'])->name('api.v1.services.show');
        Route::get('pages/{slug}', [ContentController::class, 'page'])->name('api.v1.pages.show');

        // Sprint 3: portfolio, products and industries (published, approved content only).
        Route::get('projects', [PortfolioController::class, 'projects'])->name('api.v1.projects.index');
        Route::get('projects/{slug}', [PortfolioController::class, 'project'])->name('api.v1.projects.show');
        Route::get('case-studies', [PortfolioController::class, 'caseStudies'])->name('api.v1.case-studies.index');
        Route::get('case-studies/{slug}', [PortfolioController::class, 'caseStudy'])->name('api.v1.case-studies.show');
        Route::get('products', [PortfolioController::class, 'products'])->name('api.v1.products.index');
        Route::get('products/{slug}', [PortfolioController::class, 'product'])->name('api.v1.products.show');
        Route::get('industries', [PortfolioController::class, 'industries'])->name('api.v1.industries.index');
        Route::get('industries/{slug}', [PortfolioController::class, 'industry'])->name('api.v1.industries.show');

        // Draft previews: internal token + expiring preview token (Next.js server only).
        Route::get('preview/{token}', [PortfolioController::class, 'preview'])
            ->where('token', '[A-Za-z0-9]{64}')->name('api.v1.preview');
    });

    Route::post('enquiries', [EnquiryController::class, 'store'])
        ->middleware('throttle:enquiries')
        ->name('api.v1.enquiries.store');
});

Route::fallback(fn () => ApiResponse::error('not_found', 'The requested resource was not found.', 404));

<?php

use App\Http\Controllers\Api\V1\ContentController;
use App\Http\Controllers\Api\V1\EnquiryController;
use App\Http\Controllers\Api\V1\HealthController;
use App\Http\Controllers\Api\V1\InsightsController;
use App\Http\Controllers\Api\V1\MarketingController;
use App\Http\Controllers\Api\V1\PortfolioController;
use App\Http\Controllers\Api\V1\ProcurementController;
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
            Route::get('routes', [ContentController::class, 'routes'])->name('api.v1.site.routes');
            Route::get('social-images', [ContentController::class, 'socialImages'])->name('api.v1.site.social-images');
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

        // Sprint 6: Insights (live content only).
        Route::get('insights', [InsightsController::class, 'index'])->name('api.v1.insights.index');
        Route::get('insights/topics', [InsightsController::class, 'topics'])->name('api.v1.insights.topics');
        Route::get('insights/topics/{slug}', [InsightsController::class, 'topic'])->name('api.v1.insights.topic');
        Route::get('insights/authors/{slug}', [InsightsController::class, 'author'])->name('api.v1.insights.author');
        Route::get('insights/{slug}', [InsightsController::class, 'show'])->name('api.v1.insights.show');

        // Sprint 4: procurement centre (approved, allowlisted data only).
        Route::prefix('procurement')->group(function () {
            Route::get('overview', [ProcurementController::class, 'overview'])->name('api.v1.procurement.overview');
            Route::get('profile', [ProcurementController::class, 'profile'])->name('api.v1.procurement.profile');
            Route::get('capabilities', [ProcurementController::class, 'capabilities'])->name('api.v1.procurement.capabilities');
            Route::get('documents', [ProcurementController::class, 'documents'])->name('api.v1.procurement.documents');
            Route::get('documents/{slug}', [ProcurementController::class, 'document'])->name('api.v1.procurement.documents.show');
            Route::get('documents/{slug}/file', [ProcurementController::class, 'file'])->name('api.v1.procurement.documents.file');
            Route::get('compliance', [ProcurementController::class, 'compliance'])->name('api.v1.procurement.compliance');
        });

        // Draft previews: internal token + expiring preview token (Next.js server only).
        Route::get('preview/{token}', [PortfolioController::class, 'preview'])
            ->where('token', '[A-Za-z0-9]{64}')->name('api.v1.preview');
    });

    Route::post('procurement/enquiries', [ProcurementController::class, 'storeEnquiry'])
        ->middleware('throttle:enquiries')
        ->name('api.v1.procurement.enquiries.store');
    Route::post('procurement/document-requests', [ProcurementController::class, 'storeDocumentRequest'])
        ->middleware('throttle:document-requests')
        ->name('api.v1.procurement.document-requests.store');

    // Restricted document access links: internal token required (Next.js server only), 404 otherwise.
    Route::prefix('procurement/access/{token}')->where(['token' => '[A-Za-z0-9]{64}'])
        ->middleware('throttle:procurement-access')->group(function () {
            Route::get('/', [ProcurementController::class, 'access'])->name('api.v1.procurement.access');
            Route::post('code', [ProcurementController::class, 'accessCode'])->name('api.v1.procurement.access.code');
            Route::post('verify', [ProcurementController::class, 'accessVerify'])->name('api.v1.procurement.access.verify');
            Route::get('file', [ProcurementController::class, 'accessFile'])->name('api.v1.procurement.access.file');
        });

    Route::post('enquiries', [EnquiryController::class, 'store'])
        ->middleware('throttle:enquiries')
        ->name('api.v1.enquiries.store');

    // Sprint 6: marketing (campaign pages, newsletter, analytics, provider webhook).
    Route::middleware('throttle:public-api')->group(function () {
        Route::get('campaigns/{slug}', [MarketingController::class, 'landingPage'])->name('api.v1.campaigns.show');
        Route::get('newsletter/topics', [MarketingController::class, 'topics'])->name('api.v1.newsletter.topics');
    });
    Route::post('newsletter/subscribe', [MarketingController::class, 'subscribe'])
        ->middleware('throttle:newsletter')->name('api.v1.newsletter.subscribe');
    Route::middleware('throttle:newsletter-token')->group(function () {
        Route::post('newsletter/confirm', [MarketingController::class, 'confirm'])->name('api.v1.newsletter.confirm');
        Route::get('newsletter/preferences/{token}', [MarketingController::class, 'preferences'])
            ->where('token', '[A-Za-z0-9]{48}')->name('api.v1.newsletter.preferences');
        Route::post('newsletter/preferences/{token}', [MarketingController::class, 'updatePreferences'])
            ->where('token', '[A-Za-z0-9]{48}')->name('api.v1.newsletter.preferences.update');
        Route::post('newsletter/unsubscribe/{token}', [MarketingController::class, 'unsubscribe'])
            ->where('token', '[A-Za-z0-9]{1,64}')->name('api.v1.newsletter.unsubscribe');
    });
    Route::post('analytics/events', [MarketingController::class, 'analytics'])
        ->middleware('throttle:analytics')->name('api.v1.analytics.events');
    Route::post('webhooks/ses', [MarketingController::class, 'sesWebhook'])
        ->middleware('throttle:60,1')->name('api.v1.webhooks.ses');
});

Route::fallback(fn () => ApiResponse::error('not_found', 'The requested resource was not found.', 404));

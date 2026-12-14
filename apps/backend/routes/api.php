<?php

use App\Http\Controllers\Api\V1\HealthController;
use App\Http\Controllers\Api\V1\SiteController;
use App\Http\Responses\ApiResponse;
use Illuminate\Support\Facades\Route;

/*
| Versioned public API. Every endpoint here is unauthenticated and read-only, and returns
| only data that has been explicitly approved for publication. See docs/api/OPENAPI.yaml.
*/
Route::prefix('v1')->middleware('throttle:public-api')->group(function () {
    Route::get('health', HealthController::class)->name('api.v1.health');

    Route::prefix('site')->group(function () {
        Route::get('settings', [SiteController::class, 'settings'])->name('api.v1.site.settings');
        Route::get('navigation', [SiteController::class, 'navigation'])->name('api.v1.site.navigation');
    });
});

Route::fallback(fn () => ApiResponse::error('not_found', 'The requested resource was not found.', 404));

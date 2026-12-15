<?php

use App\Http\Controllers\MediaController;
use Illuminate\Support\Facades\Route;

/*
| Laravel serves the administration panel (Filament, under /admin) and the API only.
| The public website is the Next.js application in apps/web. Requests to the backend root
| are sent to the public site rather than showing a framework page.
*/
Route::get('/', fn () => redirect()->away(config('whizzonby.frontend_url')));

// Public website images (only assets marked public). The frontend proxies /media/* here.
Route::get('/media/{uuid}.{extension}', MediaController::class)
    ->where(['uuid' => '[0-9a-f\-]{36}', 'extension' => 'jpg|png|webp'])
    ->middleware('throttle:public-api')
    ->name('media.show');

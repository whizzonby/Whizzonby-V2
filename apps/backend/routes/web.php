<?php

use Illuminate\Support\Facades\Route;

/*
| Laravel serves the administration panel (Filament, under /admin) and the API only.
| The public website is the Next.js application in apps/web. Requests to the backend root
| are sent to the public site rather than showing a framework page.
*/
Route::get('/', fn () => redirect()->away(config('whizzonby.frontend_url')));

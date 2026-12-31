<?php

namespace App\Modules\Seo;

use App\Modules\Content\Routes\PublicRouteProvider;
use App\Modules\Seo\Models\Redirect;

/** Active managed redirects and 410 Gone entries for the route manifest (ADR-046, ADR-048). */
class SeoRoutes implements PublicRouteProvider
{
    public function paths(): array
    {
        return [];
    }

    public function redirects(): array
    {
        return Redirect::query()->active()->get(['source_path', 'destination', 'status_code'])
            ->map(fn (Redirect $r) => ['from' => $r->source_path, 'to' => (string) $r->destination, 'status' => $r->status_code])->all();
    }
}

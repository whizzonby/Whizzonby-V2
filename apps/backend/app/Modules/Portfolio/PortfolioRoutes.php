<?php

namespace App\Modules\Portfolio;

use App\Modules\Content\Routes\PublicRouteProvider;
use App\Modules\Portfolio\Models\Industry;

/**
 * Published portfolio routes. A project presented by a case study has no page of its own: its
 * path permanently redirects (308) to the case study, which the Proxy now answers before
 * rendering, so the redirect status is real on the first request.
 */
class PortfolioRoutes implements PublicRouteProvider
{
    public function __construct(private readonly PublicPortfolio $portfolio) {}

    public function paths(): array
    {
        $s = $this->portfolio->snapshot();
        $paths = [];
        foreach ($s['projects'] as $p) {
            if (($p['case_study'] ?? null) === null) {
                $paths[] = $p['href'];
            }
        }
        foreach ($s['case_studies'] as $c) {
            $paths[] = $c['href'];
        }
        foreach ($s['products'] as $p) {
            $paths[] = $p['href'];
        }
        foreach (Industry::query()->published()->get(['slug']) as $i) {
            $paths[] = $i->publicPath();
        }

        return $paths;
    }

    public function redirects(): array
    {
        $out = [];
        foreach ($this->portfolio->snapshot()['projects'] as $slug => $p) {
            if (($p['case_study']['href'] ?? null) !== null) {
                $out[] = ['from' => '/our-work/'.($p['slug'] ?? $slug), 'to' => $p['case_study']['href'], 'status' => 308];
            }
        }

        return $out;
    }
}

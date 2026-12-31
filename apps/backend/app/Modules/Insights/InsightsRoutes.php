<?php

namespace App\Modules\Insights;

use App\Modules\Content\Routes\PublicRouteProvider;

/** Live articles, and topic and author pages that have live articles (ADR-046). */
class InsightsRoutes implements PublicRouteProvider
{
    public function __construct(private readonly PublicInsights $insights) {}

    public function paths(): array
    {
        return $this->insights->paths();
    }

    public function redirects(): array
    {
        return [];
    }
}

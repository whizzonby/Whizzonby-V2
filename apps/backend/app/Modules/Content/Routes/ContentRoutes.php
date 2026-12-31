<?php

namespace App\Modules\Content\Routes;

use App\Modules\Content\Models\Page;
use App\Modules\Content\Models\Service;

/** Published services and CMS pages. */
class ContentRoutes implements PublicRouteProvider
{
    public function paths(): array
    {
        return [
            ...Service::query()->published()->pluck('slug')->map(fn (string $s) => "/services/{$s}")->all(),
            ...Page::query()->published()->pluck('slug')->map(fn (string $s) => '/'.ltrim($s, '/'))->all(),
        ];
    }

    public function redirects(): array
    {
        return [];
    }
}

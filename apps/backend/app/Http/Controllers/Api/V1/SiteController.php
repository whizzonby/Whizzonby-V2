<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Resources\PublicSettingsResource;
use App\Http\Responses\ApiResponse;
use App\Modules\Content\PublicNavigation;
use App\Modules\Settings\PublicSettings;
use Illuminate\Http\JsonResponse;

class SiteController
{
    public function settings(PublicSettings $settings): JsonResponse
    {
        return ApiResponse::ok(PublicSettingsResource::make($settings->get())->resolve())
            ->header('Cache-Control', 'public, max-age=60, stale-while-revalidate=300');
    }

    public function navigation(PublicNavigation $navigation): JsonResponse
    {
        return ApiResponse::ok($navigation->get())
            ->header('Cache-Control', 'public, max-age=60, stale-while-revalidate=300');
    }
}

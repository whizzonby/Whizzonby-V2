<?php

namespace App\Http\Controllers;

use App\Modules\Content\Models\MediaAsset;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Permission;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

/**
 * Thumbnails of private images (including development fixtures) inside the admin panel only.
 * Registered as an authenticated Filament route; requires media or portfolio view permission.
 * Never cached publicly.
 */
class AdminMediaPreviewController
{
    public function __invoke(string $uuid): Response
    {
        $user = auth()->user();
        if (! $user instanceof User || (! $user->canDo(Permission::MediaView) && ! $user->canDo(Permission::PortfolioView))) {
            abort(403);
        }
        $asset = MediaAsset::query()->where('uuid', $uuid)->first();
        if ($asset === null || ! Storage::disk($asset->disk)->exists($asset->path)) {
            abort(404);
        }

        return Storage::disk($asset->disk)->response($asset->path, null, [
            'Content-Type' => $asset->mime_type,
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; img-src 'self'; style-src 'unsafe-inline'; sandbox",
            'X-Robots-Tag' => 'noindex, nofollow',
        ]);
    }
}

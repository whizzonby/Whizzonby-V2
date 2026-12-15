<?php

namespace App\Http\Controllers;

use App\Modules\Content\Models\MediaAsset;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

/**
 * Serves public website images by UUID. Private, deleted or unknown assets all return the
 * same 404, so the endpoint can't be used to discover whether a private file exists.
 */
class MediaController
{
    public function __invoke(string $uuid, string $extension): Response
    {
        $asset = MediaAsset::query()
            ->where('uuid', $uuid)
            ->where('visibility', MediaAsset::VISIBILITY_PUBLIC)
            ->first();

        if ($asset === null || pathinfo($asset->path, PATHINFO_EXTENSION) !== $extension
            || ! Storage::disk($asset->disk)->exists($asset->path)) {
            abort(404);
        }

        return Storage::disk($asset->disk)->response($asset->path, null, [
            'Content-Type' => $asset->mime_type,
            'Cache-Control' => 'public, max-age=86400',
            'X-Content-Type-Options' => 'nosniff',
            // An image never needs to run or load anything: neutralise it if opened directly.
            'Content-Security-Policy' => "default-src 'none'; img-src 'self'; style-src 'unsafe-inline'; sandbox",
            'Content-Disposition' => 'inline',
        ]);
    }
}

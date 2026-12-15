<?php

namespace App\Http\Controllers;

use App\Modules\Content\Models\MediaAsset;
use App\Modules\Portfolio\Models\PreviewToken;
use App\Modules\Portfolio\PortfolioPreview;
use App\Modules\Portfolio\PublicPortfolio;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

/**
 * Serves website images by UUID. Private, deleted, fixture or unknown assets all return the
 * same 404, so the endpoint can't be used to discover whether a private file exists.
 *
 * An asset is public when it is marked public in the media library, or (Sprint 3) when it is a
 * publication-permitted image of a publicly visible project or product. Project screenshots
 * therefore stay private until the project itself is approved and published.
 */
class MediaController
{
    public function __invoke(string $uuid, string $extension, PublicPortfolio $portfolio): Response
    {
        $asset = MediaAsset::query()->where('uuid', $uuid)->first();

        if ($asset === null || $asset->is_fixture
            || ($asset->isPrivate() && ! $portfolio->mediaIsPublic($asset))) {
            abort(404);
        }

        return $this->serve($asset, $extension, 'public, max-age=86400');
    }

    /** Draft preview images: only with a valid preview token, and only images of the previewed content. */
    public function preview(string $token, string $uuid, string $extension, PortfolioPreview $preview): Response
    {
        $previewToken = PreviewToken::findValid($token);
        $asset = MediaAsset::query()->where('uuid', $uuid)->first();

        if ($previewToken === null || $asset === null || ! $preview->mediaAllowed($previewToken, $asset)) {
            abort(404);
        }

        $response = $this->serve($asset, $extension, 'private, no-store');
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');

        return $response;
    }

    private function serve(MediaAsset $asset, string $extension, string $cacheControl): Response
    {
        if (pathinfo($asset->path, PATHINFO_EXTENSION) !== $extension || ! Storage::disk($asset->disk)->exists($asset->path)) {
            abort(404);
        }

        return Storage::disk($asset->disk)->response($asset->path, null, [
            'Content-Type' => $asset->mime_type,
            'Cache-Control' => $cacheControl,
            'X-Content-Type-Options' => 'nosniff',
            // An image never needs to run or load anything: neutralise it if opened directly.
            // This matters most for SVG diagrams.
            'Content-Security-Policy' => "default-src 'none'; img-src 'self'; style-src 'unsafe-inline'; sandbox",
            'Content-Disposition' => 'inline',
        ]);
    }
}

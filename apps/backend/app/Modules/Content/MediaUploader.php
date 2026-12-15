<?php

namespace App\Modules\Content;

use App\Modules\Content\Models\MediaAsset;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Validates and stores website images (Sprint 2 §25).
 *
 * - Decides the type from the actual bytes (finfo + GD decode), never from the extension or the
 *   client-supplied MIME type.
 * - JPEG, PNG and WebP are decoded and re-encoded with GD. This strips EXIF/GPS metadata and
 *   any appended payloads (polyglot files).
 * - SVG (architecture diagrams, Sprint 3) is accepted only after being rebuilt by the
 *   allowlist SvgSanitizer: no scripts, handlers, external references or embedded content.
 * - Stored under a random UUID name on the non-public `website_media` disk. Files are served
 *   only by MediaController, and only while the asset is marked public.
 *
 * Procurement documents (Sprint 4) will use a separate private disk and never pass through here.
 */
class MediaUploader
{
    public const DISK = 'website_media';

    public const MAX_BYTES = 8 * 1024 * 1024;

    public const MAX_DIMENSION = 6000;

    private const TYPES = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];

    /** @param array<string,mixed> $attributes alt text, caption, licence data, visibility */
    public function store(UploadedFile|string $file, array $attributes = []): MediaAsset
    {
        $path = $file instanceof UploadedFile ? $file->getRealPath() : $file;
        $original = $file instanceof UploadedFile ? $file->getClientOriginalName() : basename($file);

        if ($path === false || ! is_file($path) || ! is_readable($path)) {
            throw ValidationException::withMessages(['file' => 'The upload could not be read.']);
        }
        if (filesize($path) > self::MAX_BYTES) {
            throw ValidationException::withMessages(['file' => 'Images must be 8 MB or smaller.']);
        }

        // Suppressed: an unreadable file (e.g. locked by antivirus) must fail validation, not throw.
        $mime = @(new \finfo(FILEINFO_MIME_TYPE))->file($path) ?: '';
        $looksLikeSvg = $mime === 'image/svg+xml'
            || (in_array($mime, ['text/xml', 'application/xml', 'text/plain'], true) && strtolower(pathinfo($original, PATHINFO_EXTENSION)) === 'svg');
        if ($looksLikeSvg) {
            return $this->storeSvg((string) @file_get_contents($path), $original, $attributes);
        }
        if (! isset(self::TYPES[$mime])) {
            throw ValidationException::withMessages(['file' => 'Only JPEG, PNG, WebP and SVG (diagram) images are accepted.']);
        }

        $info = @getimagesize($path);
        $bytes = (string) @file_get_contents($path);
        $image = $info ? @imagecreatefromstring($bytes) : false;
        if ($info === false || $image === false || $info['mime'] !== $mime) {
            throw ValidationException::withMessages(['file' => 'The file is not a valid image.']);
        }
        [$width, $height] = $info;
        if ($width > self::MAX_DIMENSION || $height > self::MAX_DIMENSION || $width < 1 || $height < 1) {
            imagedestroy($image);
            throw ValidationException::withMessages(['file' => 'Images must be at most '.self::MAX_DIMENSION.' pixels on each side.']);
        }

        $encoded = $this->reencode($image, $mime);
        imagedestroy($image);

        return $this->persist($encoded, self::TYPES[$mime], $mime, $width, $height, $original, $attributes);
    }

    /** @param array<string,mixed> $attributes */
    private function storeSvg(string $svg, string $original, array $attributes): MediaAsset
    {
        $sanitizer = app(SvgSanitizer::class);
        $clean = $sanitizer->sanitise($svg);
        [$width, $height] = $sanitizer->dimensions($clean);

        return $this->persist($clean, 'svg', 'image/svg+xml', $width, $height, $original, $attributes);
    }

    /** @param array<string,mixed> $attributes */
    private function persist(string $bytes, string $extension, string $mime, ?int $width, ?int $height, string $original, array $attributes): MediaAsset
    {
        $uuid = (string) Str::uuid();
        $storedPath = 'images/'.now()->format('Y/m').'/'.$uuid.'.'.$extension;
        Storage::disk(self::DISK)->put($storedPath, $bytes);

        return MediaAsset::query()->create([
            'uuid' => $uuid,
            'disk' => self::DISK,
            'path' => $storedPath,
            'original_filename' => Str::limit(basename($original), 250, ''),
            'mime_type' => $mime,
            'size_bytes' => strlen($bytes),
            'width' => $width,
            'height' => $height,
            'visibility' => $attributes['visibility'] ?? MediaAsset::VISIBILITY_PRIVATE,
            'is_fixture' => (bool) ($attributes['is_fixture'] ?? false),
            'uploaded_by' => auth()->id(),
        ] + array_intersect_key($attributes, array_flip(['alt_text', 'caption', 'source_url', 'creator', 'licence', 'licence_url'])));
    }

    private function reencode(\GdImage $image, string $mime): string
    {
        ob_start();
        match ($mime) {
            'image/jpeg' => imagejpeg($image, null, 85),
            'image/png' => (function () use ($image) {
                imagesavealpha($image, true);
                imagepng($image, null, 7);
            })(),
            'image/webp' => imagewebp($image, null, 85),
            default => throw new \LogicException('Unsupported image type.'),
        };

        return (string) ob_get_clean();
    }
}

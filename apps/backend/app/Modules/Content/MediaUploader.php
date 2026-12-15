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
 * - JPEG, PNG and WebP only. SVG is rejected: no sanitisation pipeline exists for it.
 * - Every image is decoded and re-encoded with GD. This strips EXIF/GPS metadata and any
 *   appended payloads (polyglot files).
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
        if (! isset(self::TYPES[$mime])) {
            throw ValidationException::withMessages(['file' => 'Only JPEG, PNG and WebP images are accepted.']);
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

        $uuid = (string) Str::uuid();
        $storedPath = 'images/'.now()->format('Y/m').'/'.$uuid.'.'.self::TYPES[$mime];
        Storage::disk(self::DISK)->put($storedPath, $encoded);

        return MediaAsset::query()->create([
            'uuid' => $uuid,
            'disk' => self::DISK,
            'path' => $storedPath,
            'original_filename' => Str::limit(basename($original), 250, ''),
            'mime_type' => $mime,
            'size_bytes' => strlen($encoded),
            'width' => $width,
            'height' => $height,
            'visibility' => $attributes['visibility'] ?? MediaAsset::VISIBILITY_PRIVATE,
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

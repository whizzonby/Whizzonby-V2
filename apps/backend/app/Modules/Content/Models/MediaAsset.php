<?php

namespace App\Modules\Content\Models;

use App\Modules\Audit\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * A stored file and its licensing record. Website images are uploaded through MediaUploader
 * and served by MediaController only while `visibility` is public. Private assets are never
 * served publicly (signed temporary URLs only, after an authorisation check).
 *
 * @property int $id
 * @property string $uuid
 * @property string $disk
 * @property string $path
 * @property ?string $original_filename
 * @property string $mime_type
 * @property int $size_bytes
 * @property ?int $width
 * @property ?int $height
 * @property ?string $alt_text
 * @property ?string $caption
 * @property string $visibility
 * @property bool $is_fixture
 * @property ?string $source_url
 * @property ?string $creator
 * @property ?string $licence
 * @property ?string $licence_url
 */
class MediaAsset extends Model
{
    use Auditable, SoftDeletes;

    public const VISIBILITY_PUBLIC = 'public';

    public const VISIBILITY_PRIVATE = 'private';

    protected $guarded = ['id'];

    protected static function booted(): void
    {
        static::creating(fn (MediaAsset $m) => $m->uuid ??= (string) Str::uuid());
        // Labelled development fixtures (Sprint 3) must never become public website images.
        static::saving(function (MediaAsset $m) {
            if ($m->is_fixture && $m->visibility === self::VISIBILITY_PUBLIC) {
                throw ValidationException::withMessages(['visibility' => 'Development fixture images can never be made public.']);
            }
        });
    }

    protected function casts(): array
    {
        return ['size_bytes' => 'integer', 'width' => 'integer', 'height' => 'integer', 'is_fixture' => 'boolean'];
    }

    /** Same-origin URL served by MediaController (the frontend proxies /media to the backend). */
    public function publicUrl(): string
    {
        return '/media/'.$this->uuid.'.'.pathinfo($this->path, PATHINFO_EXTENSION);
    }

    public function isPrivate(): bool
    {
        return $this->visibility !== self::VISIBILITY_PUBLIC;
    }

    /** A short-lived signed URL. Call this only after an authorisation check. */
    public function temporaryUrl(int $minutes = 5): string
    {
        return Storage::disk($this->disk)->temporaryUrl($this->path, now()->addMinutes($minutes));
    }
}

<?php

namespace App\Modules\Content\Models;

use App\Modules\Audit\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Metadata for a stored file. Sprint 1 has no upload UI; the media library comes in a later sprint.
 * Private assets are only served through temporaryUrl(), never through a public bucket.
 *
 * @property string $uuid
 * @property string $disk
 * @property string $path
 * @property string $visibility
 */
class MediaAsset extends Model
{
    use Auditable, SoftDeletes;

    public const VISIBILITY_PUBLIC = 'public';

    public const VISIBILITY_PRIVATE = 'private';

    protected $guarded = ['id', 'uuid'];

    protected static function booted(): void
    {
        static::creating(fn (MediaAsset $m) => $m->uuid ??= (string) Str::uuid());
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

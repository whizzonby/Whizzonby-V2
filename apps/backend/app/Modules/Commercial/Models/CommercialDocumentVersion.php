<?php

namespace App\Modules\Commercial\Models;

use App\Modules\Identity\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * One immutable file version of a commercial document. The file, checksum and metadata never
 * change; only the scan/review fields are updated, by CommercialDocuments.
 *
 * @property int $id
 * @property int $commercial_document_id
 * @property string $uuid
 * @property int $version_number
 * @property string $source
 * @property string $disk
 * @property string $path
 * @property string $original_filename
 * @property string $mime_type
 * @property int $size_bytes
 * @property string $sha256
 * @property ?int $page_count
 * @property string $scan_status
 * @property ?string $scan_note
 * @property ?int $security_reviewed_by
 * @property ?Carbon $security_reviewed_at
 * @property ?string $change_summary
 * @property ?int $uploaded_by
 * @property Carbon $created_at
 * @property-read CommercialDocument $document
 */
class CommercialDocumentVersion extends Model
{
    public const UPDATED_AT = null;

    public const DISK = 'commercial_documents';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['security_reviewed_at' => 'datetime', 'created_at' => 'datetime', 'size_bytes' => 'integer'];
    }

    protected static function booted(): void
    {
        static::updating(function (CommercialDocumentVersion $v) {
            if ($v->isDirty(['path', 'sha256', 'size_bytes', 'original_filename', 'version_number', 'commercial_document_id', 'disk', 'uuid'])) {
                throw new LogicException('A commercial document version is immutable. Upload a new version instead.');
            }
        });
        static::deleting(fn () => throw new LogicException('Commercial document versions are kept as a record.'));
    }

    /** @return BelongsTo<CommercialDocument, $this> */
    public function document(): BelongsTo
    {
        return $this->belongsTo(CommercialDocument::class, 'commercial_document_id');
    }

    /** @return BelongsTo<User, $this> */
    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function isCleared(): bool
    {
        return $this->scan_status === 'cleared';
    }
}

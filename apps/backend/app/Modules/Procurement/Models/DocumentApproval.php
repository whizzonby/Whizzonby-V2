<?php

namespace App\Modules\Procurement\Models;

use App\Modules\Identity\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * Append-only approval history of a document version: who did what, when, and the file's
 * checksum at that moment (spec §13 "approval history").
 *
 * @property int $id
 * @property int $procurement_document_version_id
 * @property string $action
 * @property ?string $from_status
 * @property string $to_status
 * @property ?int $user_id
 * @property ?string $note
 * @property string $sha256
 * @property Carbon $created_at
 */
class DocumentApproval extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'procurement_document_approvals';

    protected $fillable = ['action', 'from_status', 'to_status', 'user_id', 'note', 'sha256'];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Approval history is append-only.'));
        static::deleting(fn () => throw new LogicException('Approval history is append-only.'));
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<DocumentVersion, $this> */
    public function version(): BelongsTo
    {
        return $this->belongsTo(DocumentVersion::class, 'procurement_document_version_id');
    }
}

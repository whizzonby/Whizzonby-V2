<?php

namespace App\Modules\Procurement\Models;

use App\Modules\Identity\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * An approved, generated capability statement: the exact source data used (snapshot plus its
 * SHA-256) and the immutable PDF stored as a procurement document version. Never updated or
 * deleted; regeneration creates a new version.
 *
 * @property int $id
 * @property int $capability_statement_id
 * @property int $version_number
 * @property string $version_label
 * @property array<string,mixed> $source_snapshot
 * @property string $snapshot_sha256
 * @property ?int $procurement_document_version_id
 * @property ?int $generated_by
 * @property Carbon $created_at
 * @property-read CapabilityStatement $statement
 * @property-read ?DocumentVersion $documentVersion
 */
class CapabilityStatementVersion extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['source_snapshot' => 'array', 'created_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Generated capability statement versions are immutable.'));
        static::deleting(fn () => throw new LogicException('Generated capability statement versions are immutable.'));
    }

    /** @return BelongsTo<CapabilityStatement, $this> */
    public function statement(): BelongsTo
    {
        return $this->belongsTo(CapabilityStatement::class, 'capability_statement_id');
    }

    /** @return BelongsTo<DocumentVersion, $this> */
    public function documentVersion(): BelongsTo
    {
        return $this->belongsTo(DocumentVersion::class, 'procurement_document_version_id');
    }

    /** @return BelongsTo<User, $this> */
    public function generator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'generated_by');
    }
}

<?php

namespace App\Modules\Commercial\Models;

use App\Modules\Identity\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * An approved, immutable proposal version: the exact content snapshot, its SHA-256 and the PDF.
 *
 * @property int $id
 * @property int $proposal_id
 * @property int $version_number
 * @property array<string,mixed> $snapshot
 * @property string $snapshot_sha256
 * @property ?string $change_summary
 * @property ?int $prepared_by
 * @property ?int $approved_by
 * @property Carbon $approved_at
 * @property ?string $approval_note
 * @property ?int $commercial_document_version_id
 * @property-read ?CommercialDocumentVersion $documentVersion
 */
class ProposalVersion extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['snapshot' => 'array', 'approved_at' => 'datetime', 'created_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Approved proposal versions are immutable.'));
        static::deleting(fn () => throw new LogicException('Approved proposal versions are kept as a record.'));
    }

    /** @return BelongsTo<Proposal, $this> */
    public function proposal(): BelongsTo
    {
        return $this->belongsTo(Proposal::class);
    }

    /** @return BelongsTo<CommercialDocumentVersion, $this> */
    public function documentVersion(): BelongsTo
    {
        return $this->belongsTo(CommercialDocumentVersion::class, 'commercial_document_version_id');
    }

    /** @return BelongsTo<User, $this> */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    /** @return BelongsTo<User, $this> */
    public function preparer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'prepared_by');
    }

    public function label(): string
    {
        return "v{$this->version_number}";
    }
}

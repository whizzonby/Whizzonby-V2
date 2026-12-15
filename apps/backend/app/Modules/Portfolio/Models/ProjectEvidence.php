<?php

namespace App\Modules\Portfolio\Models;

use App\Modules\Audit\Concerns\Auditable;
use App\Modules\Identity\Models\User;
use App\Modules\Portfolio\EvidenceType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

/**
 * Private supporting evidence for a project's claims (spec §6): repository links, deployment
 * records, owner confirmations, client approvals, reports. Never public, never in any API
 * payload. Files are stored on the private `evidence` disk and downloaded only through an
 * authorised admin action.
 *
 * @property int $id
 * @property int $project_id
 * @property EvidenceType $type
 * @property string $title
 * @property ?string $reference
 * @property ?string $file_path
 * @property ?string $file_name
 * @property ?string $file_mime
 * @property ?string $notes
 * @property ?Carbon $verified_at
 * @property ?int $verified_by
 */
class ProjectEvidence extends Model
{
    use Auditable;

    public const DISK = 'evidence';

    protected $table = 'project_evidence';

    protected $fillable = ['type', 'title', 'reference', 'file_path', 'file_name', 'file_mime', 'notes'];

    protected function casts(): array
    {
        return ['type' => EvidenceType::class, 'verified_at' => 'datetime'];
    }

    /** Evidence references can include private repository addresses: keep them out of the audit log. */
    public function auditRedacted(): array
    {
        return ['reference', 'notes', 'file_path'];
    }

    protected static function booted(): void
    {
        static::creating(fn (ProjectEvidence $e) => $e->created_by ??= auth()->id());
        static::saving(function (ProjectEvidence $e) {
            $e->title = trim(strip_tags($e->title));
            $e->reference = $e->reference !== null ? trim(strip_tags($e->reference)) ?: null : null;
            $e->notes = $e->notes !== null ? trim(strip_tags($e->notes)) ?: null : null;
        });
        static::deleted(function (ProjectEvidence $e) {
            if ($e->file_path !== null) {
                Storage::disk(self::DISK)->delete($e->file_path);
            }
        });
    }

    /** @return BelongsTo<Project, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /** @return BelongsTo<User, $this> */
    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }
}

<?php

namespace App\Modules\Procurement\Models;

use App\Modules\Audit\Concerns\Auditable;
use App\Modules\Identity\Models\User;
use App\Modules\Procurement\DocumentWorkflow;
use App\Modules\Procurement\Enums\ScanStatus;
use App\Modules\Procurement\Enums\VersionStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * One immutable version of a procurement document (spec §13–§14).
 *
 * - The file is stored once under a UUID on the private `procurement_documents` disk, with its
 *   SHA-256. File fields can never change after creation; a different file is a new version.
 * - Issue, review and expiry dates and the change summary can be edited only while the version
 *   is a Draft or Returned. From submission onwards the version is frozen: "a material change
 *   requires fresh approval" is enforced by making the change impossible.
 * - `status` changes only through DocumentWorkflow.
 *
 * @property int $id
 * @property int $procurement_document_id
 * @property string $uuid
 * @property int $version_number
 * @property string $version_label
 * @property VersionStatus $status
 * @property string $source
 * @property string $disk
 * @property string $path
 * @property string $original_filename
 * @property string $mime_type
 * @property int $size_bytes
 * @property string $sha256
 * @property ?int $page_count
 * @property ScanStatus $scan_status
 * @property ?array<int,string> $content_flags
 * @property ?int $security_reviewed_by
 * @property ?Carbon $security_reviewed_at
 * @property ?string $security_review_note
 * @property ?Carbon $issue_date
 * @property ?Carbon $review_date
 * @property ?Carbon $expiry_date
 * @property ?string $change_summary
 * @property ?int $uploaded_by
 * @property ?int $submitted_by
 * @property ?Carbon $submitted_at
 * @property ?int $approved_by
 * @property ?Carbon $approved_at
 * @property ?int $published_by
 * @property ?Carbon $published_at
 * @property ?Carbon $retired_at
 * @property ?string $retirement_reason
 * @property Carbon $created_at
 * @property-read ProcurementDocument $document
 */
class DocumentVersion extends Model
{
    use Auditable;

    public const DISK = 'procurement_documents';

    protected $table = 'procurement_document_versions';

    /** Editable before submission only. */
    protected $fillable = ['version_label', 'issue_date', 'review_date', 'expiry_date', 'change_summary'];

    private const FILE_FIELDS = ['uuid', 'disk', 'path', 'original_filename', 'mime_type', 'size_bytes', 'sha256', 'procurement_document_id', 'version_number', 'source'];

    private const FROZEN_AFTER_SUBMISSION = ['version_label', 'issue_date', 'review_date', 'expiry_date', 'change_summary'];

    protected function casts(): array
    {
        return [
            'status' => VersionStatus::class,
            'scan_status' => ScanStatus::class,
            'content_flags' => 'array',
            'issue_date' => 'date',
            'review_date' => 'date',
            'expiry_date' => 'date',
            'security_reviewed_at' => 'datetime',
            'submitted_at' => 'datetime',
            'approved_at' => 'datetime',
            'published_at' => 'datetime',
            'retired_at' => 'datetime',
        ];
    }

    public function auditRedacted(): array
    {
        return ['path'];
    }

    protected static function booted(): void
    {
        static::updating(function (DocumentVersion $v) {
            foreach (self::FILE_FIELDS as $field) {
                if ($v->isDirty($field)) {
                    throw new LogicException('A document version\'s file is immutable. Upload a new version instead.');
                }
            }
            $editable = in_array($v->getOriginal('status'), [VersionStatus::Draft, VersionStatus::Returned], true);
            if (! $editable) {
                foreach (self::FROZEN_AFTER_SUBMISSION as $field) {
                    if ($v->isDirty($field)) {
                        throw new LogicException('This version has been submitted for approval and can no longer be edited. Create a new version.');
                    }
                }
            }
            if ($v->isDirty('status') && ! DocumentWorkflow::isTransitioning()) {
                throw new LogicException('Version status can only change through the document workflow.');
            }
        });

        static::deleting(function (DocumentVersion $v) {
            if (! in_array($v->status, [VersionStatus::Draft, VersionStatus::Returned], true) || $v->approvals()->exists()) {
                throw new LogicException('Only unsubmitted draft versions can be deleted. Approved versions are kept as a record.');
            }
        });
    }

    /** @return BelongsTo<ProcurementDocument, $this> */
    public function document(): BelongsTo
    {
        return $this->belongsTo(ProcurementDocument::class, 'procurement_document_id');
    }

    /** @return HasMany<DocumentApproval, $this> */
    public function approvals(): HasMany
    {
        return $this->hasMany(DocumentApproval::class, 'procurement_document_version_id')->latest('id');
    }

    /** @return BelongsTo<User, $this> */
    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    /** @return BelongsTo<User, $this> */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    /** @return BelongsTo<User, $this> */
    public function publisher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'published_by');
    }

    /** @return BelongsTo<User, $this> */
    public function securityReviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'security_reviewed_by');
    }

    public function isExpired(): bool
    {
        return $this->expiry_date !== null && $this->expiry_date->lt(today());
    }

    /** Can people outside the organisation currently obtain this version (directly or by grant)? */
    public function isDistributable(): bool
    {
        return $this->status === VersionStatus::Published && ! $this->isExpired()
            && $this->scan_status === ScanStatus::Cleared && $this->document->isAvailable();
    }

    public function fileType(): string
    {
        return match ($this->mime_type) {
            'application/pdf' => 'PDF',
            default => strtoupper(pathinfo($this->original_filename, PATHINFO_EXTENSION)) ?: 'File',
        };
    }

    /** A safe download filename derived from the document slug and version, never from user input. */
    public function downloadName(): string
    {
        return $this->document->slug.'-v'.preg_replace('/[^0-9A-Za-z.\-]/', '', $this->version_label).'.pdf';
    }
}

<?php

namespace App\Modules\Procurement\Models;

use App\Modules\Audit\Concerns\Auditable;
use App\Modules\Content\HtmlSanitizer;
use App\Modules\Identity\Models\User;
use App\Modules\Procurement\Enums\ComplianceBasis;
use App\Modules\Procurement\Enums\ComplianceStatus;
use App\Modules\Procurement\Enums\VersionStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A statement on the compliance and assurance page (spec §17), e.g. "Information security
 * approach". Each topic states its basis (approved policy, internal commitment, implemented
 * control, independent credential) so a policy is never presented as certification.
 *
 * Draft → Approved (procurement.verify) → Published (procurement.documents.publish). Changing an
 * approved statement returns it to Draft and takes it off the website.
 *
 * @property int $id
 * @property string $key
 * @property string $title
 * @property ComplianceBasis $basis
 * @property string $summary
 * @property ?string $body
 * @property ?int $procurement_document_id
 * @property ComplianceStatus $status
 * @property ?int $approved_by
 * @property ?Carbon $approved_at
 * @property ?string $approved_fingerprint
 * @property ?Carbon $published_at
 * @property int $display_order
 * @property-read ?ProcurementDocument $document
 */
class ComplianceTopic extends Model
{
    use Auditable;

    /** Mirrors the column defaults, so a new model's in-memory state matches the database. */
    protected $attributes = [
        'status' => 'draft',
        'display_order' => 0,
    ];

    protected $fillable = ['key', 'title', 'basis', 'summary', 'body', 'procurement_document_id', 'display_order'];

    protected function casts(): array
    {
        return [
            'basis' => ComplianceBasis::class,
            'status' => ComplianceStatus::class,
            'approved_at' => 'datetime',
            'published_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (ComplianceTopic $t) {
            if ($t->isDirty('body') && $t->body !== null) {
                $t->body = app(HtmlSanitizer::class)->clean($t->body);
            }
            if ($t->exists && $t->approved_fingerprint !== null && $t->fingerprint() !== $t->approved_fingerprint && ! $t->isDirty('approved_fingerprint')) {
                $t->status = ComplianceStatus::Draft;
                $t->approved_fingerprint = null;
                $t->approved_at = null;
                $t->approved_by = null;
                $t->published_at = null;
            }
        });
    }

    public function fingerprint(): string
    {
        return hash('sha256', json_encode([$this->title, $this->basis->value, $this->summary, $this->body, $this->procurement_document_id]) ?: '');
    }

    /** @return list<string> */
    public function approvalBlockers(): array
    {
        $linked = $this->document?->publishedVersion;

        return array_values(array_filter([
            trim($this->summary) === '' ? 'Add a summary.' : null,
            $this->basis === ComplianceBasis::ApprovedPolicy && ($linked === null || $linked->status !== VersionStatus::Published)
                ? 'A statement based on an approved policy must link to that policy, published in the document library.' : null,
            $this->basis === ComplianceBasis::IndependentCredential
                ? 'Independently issued credentials are shown from Certifications & Credentials, not as a compliance statement.' : null,
        ]));
    }

    /** @return BelongsTo<ProcurementDocument, $this> */
    public function document(): BelongsTo
    {
        return $this->belongsTo(ProcurementDocument::class, 'procurement_document_id');
    }

    /** @return BelongsTo<User, $this> */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    /** @param Builder<ComplianceTopic> $q */
    public function scopePublished(Builder $q): void
    {
        $q->where('status', ComplianceStatus::Published)->whereNotNull('approved_fingerprint');
    }
}

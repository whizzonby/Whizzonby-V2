<?php

namespace App\Modules\Procurement\Models;

use App\Modules\Audit\Concerns\Auditable;
use App\Modules\Identity\Models\User;
use App\Modules\Procurement\Enums\RequestStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A visitor's request for an "available on request" document (spec §15). Personal data: access
 * needs procurement.requests.view, and personal fields are redacted from the audit log.
 * Mass assignment covers workflow fields only; DocumentRequestService builds the record.
 *
 * @property int $id
 * @property string $reference
 * @property int $procurement_document_id
 * @property string $full_name
 * @property string $email
 * @property string $organisation
 * @property ?string $job_title
 * @property ?string $country
 * @property ?string $procurement_reference
 * @property string $purpose
 * @property RequestStatus $status
 * @property ?int $assigned_to
 * @property ?int $decided_by
 * @property ?Carbon $decided_at
 * @property ?string $decision_note
 * @property ?string $internal_notes
 * @property string $privacy_notice_version
 * @property ?string $ip_hash
 * @property string $fingerprint
 * @property ?string $spam_reason
 * @property ?Carbon $acknowledged_at
 * @property ?Carbon $internal_notified_at
 * @property Carbon $created_at
 * @property-read ProcurementDocument $document
 */
class DocumentRequest extends Model
{
    use Auditable;

    protected $table = 'procurement_document_requests';

    protected $fillable = ['assigned_to', 'internal_notes'];

    protected function casts(): array
    {
        return [
            'status' => RequestStatus::class,
            'decided_at' => 'datetime',
            'acknowledged_at' => 'datetime',
            'internal_notified_at' => 'datetime',
        ];
    }

    public function auditRedacted(): array
    {
        return ['full_name', 'email', 'organisation', 'job_title', 'purpose', 'procurement_reference', 'ip_hash', 'fingerprint', 'internal_notes', 'decision_note'];
    }

    public function auditIgnored(): array
    {
        return ['acknowledged_at', 'internal_notified_at'];
    }

    /** @return BelongsTo<ProcurementDocument, $this> */
    public function document(): BelongsTo
    {
        return $this->belongsTo(ProcurementDocument::class, 'procurement_document_id');
    }

    /** @return HasMany<AccessGrant, $this> */
    public function grants(): HasMany
    {
        return $this->hasMany(AccessGrant::class, 'procurement_document_request_id')->latest('id');
    }

    /** @return BelongsTo<User, $this> */
    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    /** @return BelongsTo<User, $this> */
    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    public function isSpam(): bool
    {
        return $this->status === RequestStatus::Spam;
    }
}

<?php

namespace App\Modules\Procurement\Models;

use App\Modules\Audit\Concerns\Auditable;
use App\Modules\Procurement\Concerns\RequiresVerification;
use App\Modules\Procurement\Enums\CredentialStatus;
use App\Modules\Procurement\Enums\CredentialType;
use App\Modules\Procurement\Enums\VerificationStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A certification, accreditation, membership or qualification (spec §19).
 *
 * Public display needs: a company-held credential (individual qualifications are never shown as
 * corporate accreditation), verified, active (not revoked or withdrawn), not expired and
 * explicitly public.
 *
 * @property int $id
 * @property string $name
 * @property string $issuer
 * @property CredentialType $credential_type
 * @property string $holder_type
 * @property ?string $holder_name
 * @property ?string $scope
 * @property ?string $reference_number
 * @property ?Carbon $issue_date
 * @property ?Carbon $expiry_date
 * @property ?string $verification_url
 * @property ?string $evidence_path
 * @property ?string $evidence_filename
 * @property ?int $responsible_user_id
 * @property CredentialStatus $status
 * @property VerificationStatus $verification_status
 * @property ?int $verified_by
 * @property ?Carbon $verified_at
 * @property bool $is_public
 * @property ?string $internal_notes
 * @property bool $is_fixture
 */
class SupplierCredential extends Model
{
    use Auditable, RequiresVerification;

    /** Mirrors the column defaults, so a new model's in-memory state matches the database. */
    protected $attributes = [
        'status' => 'active',
        'holder_type' => 'company',
        'verification_status' => 'unverified',
        'is_public' => false,
        'is_fixture' => false,
    ];

    protected $fillable = ['name', 'issuer', 'credential_type', 'holder_type', 'holder_name', 'scope', 'reference_number', 'issue_date',
        'expiry_date', 'verification_url', 'evidence_path', 'evidence_filename', 'responsible_user_id', 'status',
        'verification_status', 'is_public', 'internal_notes'];

    protected function casts(): array
    {
        return [
            'credential_type' => CredentialType::class,
            'status' => CredentialStatus::class,
            'verification_status' => VerificationStatus::class,
            'issue_date' => 'date',
            'expiry_date' => 'date',
            'verified_at' => 'datetime',
            'is_public' => 'boolean',
            'is_fixture' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (SupplierCredential $c) {
            // Individual qualifications can never be published as company credentials.
            if ($c->holder_type === 'individual' || $c->credential_type === CredentialType::IndividualQualification) {
                $c->is_public = false;
            }
        });
    }

    public function materialFields(): array
    {
        return ['name', 'issuer', 'credential_type', 'holder_type', 'scope', 'reference_number', 'issue_date', 'expiry_date', 'verification_url', 'status', 'evidence_path'];
    }

    public function auditRedacted(): array
    {
        return ['internal_notes', 'evidence_path'];
    }

    public function isCurrent(): bool
    {
        return $this->status === CredentialStatus::Active && ($this->expiry_date === null || $this->expiry_date->gte(today()));
    }

    /** @param Builder<SupplierCredential> $q */
    public function scopePubliclyListed(Builder $q): void
    {
        $q->where('holder_type', 'company')->where('credential_type', '!=', CredentialType::IndividualQualification)
            ->where('status', CredentialStatus::Active)->where('verification_status', VerificationStatus::Verified)->where('is_public', true)
            ->where(fn (Builder $d) => $d->whereNull('expiry_date')->orWhere('expiry_date', '>=', today()))
            ->when(app()->isProduction(), fn (Builder $q) => $q->where('is_fixture', false));
    }
}

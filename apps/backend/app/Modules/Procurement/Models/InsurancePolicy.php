<?php

namespace App\Modules\Procurement\Models;

use App\Modules\Audit\Concerns\Auditable;
use App\Modules\Procurement\Concerns\RequiresVerification;
use App\Modules\Procurement\Enums\InsuranceType;
use App\Modules\Procurement\Enums\VerificationStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * An insurance policy (spec §20). Private by default. Public disclosure is a separate, verified
 * approval; the policy reference and documents are never public, and the coverage amount is
 * shown only when disclosing it is explicitly approved too.
 *
 * @property int $id
 * @property InsuranceType $insurance_type
 * @property ?string $provider
 * @property ?string $policy_reference
 * @property ?string $coverage_amount
 * @property ?string $currency
 * @property ?string $territorial_scope
 * @property ?Carbon $start_date
 * @property ?Carbon $expiry_date
 * @property ?string $evidence_path
 * @property ?string $evidence_filename
 * @property ?int $responsible_user_id
 * @property VerificationStatus $verification_status
 * @property ?int $verified_by
 * @property ?Carbon $verified_at
 * @property bool $disclosure_approved
 * @property bool $disclose_amount
 * @property ?int $disclosure_approved_by
 * @property ?Carbon $disclosure_approved_at
 * @property ?string $internal_notes
 * @property bool $is_fixture
 */
class InsurancePolicy extends Model
{
    use Auditable, RequiresVerification;

    /** Mirrors the column defaults, so a new model's in-memory state matches the database. */
    protected $attributes = [
        'verification_status' => 'unverified',
        'disclosure_approved' => false,
        'disclose_amount' => false,
        'is_fixture' => false,
    ];

    protected $fillable = ['insurance_type', 'provider', 'policy_reference', 'coverage_amount', 'currency', 'territorial_scope', 'start_date',
        'expiry_date', 'evidence_path', 'evidence_filename', 'responsible_user_id', 'verification_status', 'disclosure_approved',
        'disclose_amount', 'internal_notes'];

    protected function casts(): array
    {
        return [
            'insurance_type' => InsuranceType::class,
            'verification_status' => VerificationStatus::class,
            'coverage_amount' => 'decimal:2',
            'start_date' => 'date',
            'expiry_date' => 'date',
            'verified_at' => 'datetime',
            'disclosure_approved' => 'boolean',
            'disclose_amount' => 'boolean',
            'disclosure_approved_at' => 'datetime',
            'is_fixture' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (InsurancePolicy $p) {
            if ($p->isDirty('disclosure_approved')) {
                $p->disclosure_approved_at = $p->disclosure_approved ? now() : null;
                $p->disclosure_approved_by = $p->disclosure_approved ? auth()->id() : null;
            }
            if (! $p->disclosure_approved) {
                $p->disclose_amount = false;
            }
        });
    }

    public function materialFields(): array
    {
        return ['insurance_type', 'provider', 'policy_reference', 'coverage_amount', 'currency', 'territorial_scope', 'start_date', 'expiry_date', 'evidence_path'];
    }

    public function publicationFields(): array
    {
        return ['disclosure_approved', 'disclose_amount'];
    }

    public function auditRedacted(): array
    {
        return ['policy_reference', 'internal_notes', 'evidence_path'];
    }

    public function isCurrent(): bool
    {
        return ($this->start_date === null || $this->start_date->lte(today())) && $this->expiry_date !== null && $this->expiry_date->gte(today());
    }

    /** @param Builder<InsurancePolicy> $q */
    public function scopePubliclyListed(Builder $q): void
    {
        // An expiry date is required for public display: open-ended cover can't be confirmed as current.
        $q->where('verification_status', VerificationStatus::Verified)->where('disclosure_approved', true)
            ->whereNotNull('expiry_date')->where('expiry_date', '>=', today())
            ->where(fn (Builder $d) => $d->whereNull('start_date')->orWhere('start_date', '<=', today()))
            ->when(app()->isProduction(), fn (Builder $q) => $q->where('is_fixture', false));
    }
}

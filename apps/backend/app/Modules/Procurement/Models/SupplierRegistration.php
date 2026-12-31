<?php

namespace App\Modules\Procurement\Models;

use App\Modules\Audit\Concerns\Auditable;
use App\Modules\Procurement\Concerns\RequiresVerification;
use App\Modules\Procurement\Enums\RegistrationStatus;
use App\Modules\Procurement\Enums\VerificationStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A supplier register or procurement portal record (spec §18). Never stores passwords or
 * account credentials. Public only when Registered, verified, explicitly public and not
 * expired; the identifier is shown only when separately allowed.
 *
 * @property int $id
 * @property string $platform_name
 * @property ?string $official_url
 * @property ?string $jurisdiction
 * @property ?string $registration_type
 * @property ?string $supplier_identifier
 * @property RegistrationStatus $status
 * @property ?Carbon $registration_date
 * @property ?Carbon $renewal_date
 * @property ?Carbon $expiry_date
 * @property ?int $responsible_user_id
 * @property ?string $evidence_path
 * @property ?string $evidence_filename
 * @property ?string $internal_notes
 * @property bool $is_public
 * @property bool $show_identifier
 * @property VerificationStatus $verification_status
 * @property ?int $verified_by
 * @property ?Carbon $verified_at
 * @property bool $is_fixture
 */
class SupplierRegistration extends Model
{
    use Auditable, RequiresVerification;

    /** Mirrors the column defaults, so a new model's in-memory state matches the database. */
    protected $attributes = [
        'status' => 'not_started',
        'verification_status' => 'unverified',
        'is_public' => false,
        'show_identifier' => false,
        'is_fixture' => false,
    ];

    protected $fillable = ['platform_name', 'official_url', 'jurisdiction', 'registration_type', 'supplier_identifier', 'status',
        'registration_date', 'renewal_date', 'expiry_date', 'responsible_user_id', 'evidence_path', 'evidence_filename',
        'internal_notes', 'is_public', 'show_identifier', 'verification_status'];

    protected function casts(): array
    {
        return [
            'status' => RegistrationStatus::class,
            'verification_status' => VerificationStatus::class,
            'registration_date' => 'date',
            'renewal_date' => 'date',
            'expiry_date' => 'date',
            'verified_at' => 'datetime',
            'is_public' => 'boolean',
            'show_identifier' => 'boolean',
            'is_fixture' => 'boolean',
        ];
    }

    public function materialFields(): array
    {
        return ['platform_name', 'supplier_identifier', 'status', 'registration_type', 'registration_date', 'expiry_date', 'evidence_path'];
    }

    public function publicationFields(): array
    {
        return ['is_public', 'show_identifier'];
    }

    public function auditRedacted(): array
    {
        return ['supplier_identifier', 'internal_notes', 'evidence_path'];
    }

    /** @param Builder<SupplierRegistration> $q */
    public function scopePubliclyListed(Builder $q): void
    {
        $q->where('status', RegistrationStatus::Registered)->where('verification_status', VerificationStatus::Verified)
            ->where('is_public', true)
            ->where(fn (Builder $d) => $d->whereNull('expiry_date')->orWhere('expiry_date', '>=', today()))
            ->when(app()->isProduction(), fn (Builder $q) => $q->where('is_fixture', false));
    }
}

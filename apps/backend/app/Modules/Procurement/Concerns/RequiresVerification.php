<?php

namespace App\Modules\Procurement\Concerns;

use App\Modules\Identity\Models\User;
use App\Modules\Identity\Permission;
use App\Modules\Procurement\Enums\VerificationStatus;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Verification for supplier records (registrations, credentials, insurance), following the
 * company-settings pattern from Sprint 2:
 *
 * - Only holders of procurement.verify can verify a record or make it public. Checked here as
 *   well as in the admin UI.
 * - Changing any material field of a verified record drops it back to Unverified in the same
 *   save, so it disappears from public pages until someone checks it again.
 * - Verifying records who verified it and when.
 *
 * @mixin Model
 */
trait RequiresVerification
{
    /** @return list<string> attributes whose change invalidates a verification */
    abstract public function materialFields(): array;

    /** @return list<string> attributes that publish the record (or part of it) */
    public function publicationFields(): array
    {
        return ['is_public'];
    }

    public static function bootRequiresVerification(): void
    {
        static::saving(function (self $m) {
            $user = auth()->user();
            $verifying = $m->isDirty('verification_status') && $m->verification_status === VerificationStatus::Verified;
            $publishing = collect($m->publicationFields())->contains(fn (string $f) => $m->isDirty($f) && (bool) $m->{$f});
            if ($user !== null && ! $user->can(Permission::ProcurementVerify->value) && ($verifying || $publishing)) {
                throw new AuthorizationException('You are not permitted to verify supplier records or approve their publication.');
            }

            if ($m->exists && ! $verifying && $m->getOriginal('verification_status') === VerificationStatus::Verified
                && collect($m->materialFields())->contains(fn (string $f) => $m->isDirty($f))) {
                $m->verification_status = VerificationStatus::Unverified;
            }

            if ($m->isDirty('verification_status')) {
                $verified = $m->verification_status === VerificationStatus::Verified;
                $m->verified_at = $verified ? now() : null;
                $m->verified_by = $verified ? auth()->id() : null;
            }
        });
    }

    public function isVerified(): bool
    {
        return $this->verification_status === VerificationStatus::Verified;
    }

    /** @return BelongsTo<User, $this> */
    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    /** @return BelongsTo<User, $this> */
    public function responsible(): BelongsTo
    {
        return $this->belongsTo(User::class, 'responsible_user_id');
    }
}

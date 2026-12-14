<?php

namespace App\Modules\Settings\Models;

use App\Modules\Audit\Concerns\Auditable;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Permission;
use App\Modules\Settings\SettingsRegistry;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $group
 * @property string $key
 * @property mixed $value
 * @property bool $is_public
 * @property bool $is_verified
 * @property ?Carbon $verified_at
 * @property ?int $verified_by
 */
class SiteSetting extends Model
{
    use Auditable;

    protected $fillable = ['group', 'key', 'value', 'is_public', 'is_verified', 'updated_by'];

    protected function casts(): array
    {
        return [
            'value' => 'json',
            'is_public' => 'boolean',
            'is_verified' => 'boolean',
            'verified_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (SiteSetting $s) {
            // Defence in depth: only users with settings.verify can verify a fact or change its visibility.
            // (Losing verification because the value changed is always allowed; that happens below.)
            $user = auth()->user();
            if ($user !== null && ! $user->can(Permission::SettingsVerify->value)
                && ($s->isDirty('is_public') && $s->is_public || $s->isDirty('is_verified') && $s->is_verified)) {
                throw new AuthorizationException('You are not permitted to verify or publish company information.');
            }

            // A changed value has to be verified again before it can be published.
            if ($s->exists && $s->isDirty('value') && ! $s->isDirty('is_verified')) {
                $s->is_verified = false;
            }

            if ($s->isDirty('is_verified')) {
                $s->verified_at = $s->is_verified ? now() : null;
                $s->verified_by = $s->is_verified ? auth()->id() : null;
            }

            // Keys the registry marks as internal can never be made public.
            if (! SettingsRegistry::isPublishable($s->group, $s->key)) {
                $s->is_public = false;
            }
        });
    }

    /** @param Builder<SiteSetting> $q */
    public function scopePubliclyVisible(Builder $q): void
    {
        $q->where('is_public', true)->where('is_verified', true)->whereNotNull('value');
    }

    /** @return BelongsTo<User, $this> */
    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    public function isPublished(): bool
    {
        return $this->is_public && $this->is_verified && filled($this->value)
            && SettingsRegistry::isPublishable($this->group, $this->key);
    }
}

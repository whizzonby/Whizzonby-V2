<?php

namespace App\Modules\Settings\Models;

use App\Modules\Audit\Concerns\Auditable;
use App\Modules\Identity\Permission;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $platform
 * @property string $label
 * @property string $url
 * @property bool $is_published
 * @property int $sort_order
 */
class SocialLink extends Model
{
    use Auditable;

    public const PLATFORMS = [
        'linkedin' => 'LinkedIn',
        'github' => 'GitHub',
        'x' => 'X',
        'youtube' => 'YouTube',
        'facebook' => 'Facebook',
        'instagram' => 'Instagram',
    ];

    protected $fillable = ['platform', 'label', 'url', 'is_published', 'sort_order'];

    protected function casts(): array
    {
        return ['is_published' => 'boolean', 'sort_order' => 'integer'];
    }

    protected static function booted(): void
    {
        static::saving(function (SocialLink $l) {
            $user = auth()->user();
            if ($user !== null && $l->isDirty('is_published') && $l->is_published && ! $user->can(Permission::SettingsVerify->value)) {
                throw new AuthorizationException('You are not permitted to publish social profiles.');
            }
        });
    }

    /** @param Builder<SocialLink> $q */
    public function scopePublished(Builder $q): void
    {
        $q->where('is_published', true)->orderBy('sort_order');
    }
}

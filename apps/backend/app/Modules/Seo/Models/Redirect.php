<?php

namespace App\Modules\Seo\Models;

use App\Modules\Audit\Concerns\Auditable;
use App\Modules\Identity\Models\User;
use App\Modules\Seo\RedirectValidator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A managed redirect or 410 Gone (spec §42, ADR-048). Every save is validated: internal
 * destinations only, no loops, no chains, no shadowing a published page.
 *
 * @property int $id
 * @property string $source_path
 * @property ?string $destination
 * @property int $status_code
 * @property string $reason
 * @property string $origin
 * @property bool $is_active
 * @property ?int $created_by
 * @property ?int $updated_by
 * @property-read ?User $creator
 */
class Redirect extends Model
{
    use Auditable;

    public const STATUSES = [301 => '301 Moved permanently', 308 => '308 Permanent (keeps method)', 302 => '302 Found (temporary)',
        307 => '307 Temporary (keeps method)', 410 => '410 Gone (no destination)'];

    protected $table = 'seo_redirects';

    protected $fillable = ['source_path', 'destination', 'status_code', 'reason', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'status_code' => 'integer'];
    }

    protected static function booted(): void
    {
        static::saving(function (Redirect $r) {
            app(RedirectValidator::class)->validate($r);
            $r->updated_by = auth()->id() ?? $r->updated_by;
            $r->created_by ??= auth()->id();
        });
    }

    /** @param Builder<Redirect> $q */
    public function scopeActive(Builder $q): void
    {
        $q->where('is_active', true);
    }

    public function isPermanent(): bool
    {
        return in_array($this->status_code, [301, 308], true);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}

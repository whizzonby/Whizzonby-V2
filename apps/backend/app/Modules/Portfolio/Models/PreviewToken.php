<?php

namespace App\Modules\Portfolio\Models;

use App\Modules\Identity\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * An expiring credential for an authenticated administrator's draft preview (spec §33).
 *
 * - 256 bits of randomness; only a SHA-256 hash is stored, so a database read can't be replayed.
 * - Valid for PREVIEW_TTL_MINUTES (30) only, and only for the record (or the portfolio landing
 *   layout) it was issued for.
 * - Redeemable only by the Next.js server: the API requires the internal token as well.
 *
 * @property int $id
 * @property string $token_hash
 * @property string $scope
 * @property ?string $previewable_type
 * @property ?int $previewable_id
 * @property int $created_by
 * @property Carbon $expires_at
 * @property ?Carbon $last_used_at
 */
class PreviewToken extends Model
{
    public const UPDATED_AT = null;

    public const TTL_MINUTES = 30;

    public const SCOPE_RECORD = 'record';

    public const SCOPE_PORTFOLIO = 'portfolio';

    protected $fillable = ['token_hash', 'scope', 'previewable_type', 'previewable_id', 'created_by', 'expires_at'];

    protected function casts(): array
    {
        return ['expires_at' => 'datetime', 'last_used_at' => 'datetime', 'created_at' => 'datetime'];
    }

    /** Issues a token and returns the plaintext (shown once, in the preview link). */
    public static function issue(User $user, ?Model $record = null): string
    {
        $plain = Str::random(64);
        self::query()->create([
            'token_hash' => hash('sha256', $plain),
            'scope' => $record ? self::SCOPE_RECORD : self::SCOPE_PORTFOLIO,
            'previewable_type' => $record?->getMorphClass(),
            'previewable_id' => $record?->getKey(),
            'created_by' => $user->id,
            'expires_at' => now()->addMinutes(self::TTL_MINUTES),
        ]);

        return $plain;
    }

    public static function findValid(string $plain): ?self
    {
        if (! preg_match('/^[A-Za-z0-9]{64}$/', $plain)) {
            return null;
        }
        $token = self::query()->where('token_hash', hash('sha256', $plain))->where('expires_at', '>', now())->first();
        $creator = $token?->creator;
        // A deactivated administrator's previews stop working immediately.
        if ($token === null || $creator === null || ! $creator->is_active) {
            return null;
        }

        return $token;
    }

    /** @return MorphTo<Model, $this> */
    public function previewable(): MorphTo
    {
        return $this->morphTo();
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}

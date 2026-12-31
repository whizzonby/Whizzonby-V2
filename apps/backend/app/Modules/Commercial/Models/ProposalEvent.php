<?php

namespace App\Modules\Commercial\Models;

use App\Modules\Identity\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * Append-only proposal history: submissions for review, approvals (with self-approval notes),
 * submissions, outcomes, revisions and withdrawals.
 *
 * @property string $action
 * @property ?string $from_status
 * @property string $to_status
 * @property ?int $user_id
 * @property ?string $note
 * @property ?int $proposal_version_id
 */
class ProposalEvent extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Proposal history is append-only.'));
        static::deleting(fn () => throw new LogicException('Proposal history is append-only.'));
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<ProposalVersion, $this> */
    public function version(): BelongsTo
    {
        return $this->belongsTo(ProposalVersion::class, 'proposal_version_id');
    }
}

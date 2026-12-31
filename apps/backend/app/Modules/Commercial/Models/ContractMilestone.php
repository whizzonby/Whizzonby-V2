<?php

namespace App\Modules\Commercial\Models;

use App\Modules\Notifications\NotificationType;
use App\Modules\Notifications\Remindable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A contract milestone date with a reminder.
 *
 * @property int $id
 * @property int $contract_id
 * @property string $title
 * @property Carbon $due_on
 * @property ?Carbon $completed_at
 * @property-read Contract $contract
 */
class ContractMilestone extends Model implements Remindable
{
    public $timestamps = false;

    protected $fillable = ['title', 'due_on', 'completed_at'];

    protected function casts(): array
    {
        return ['due_on' => 'date', 'completed_at' => 'datetime'];
    }

    /** @return BelongsTo<Contract, $this> */
    public function contract(): BelongsTo
    {
        return $this->belongsTo(Contract::class);
    }

    public function reminderIsActive(): bool
    {
        return $this->completed_at === null && $this->contract->reminderIsActive();
    }

    public function reminderRecipients(): array
    {
        return $this->contract->reminderRecipients();
    }

    public function reminderType(): NotificationType
    {
        return NotificationType::ContractDeadline;
    }

    public function reminderUrl(): string
    {
        return $this->contract->reminderUrl();
    }
}

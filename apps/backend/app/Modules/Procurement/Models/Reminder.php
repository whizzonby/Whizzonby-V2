<?php

namespace App\Modules\Procurement\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Ledger of reminder windows already handled for a deadline (sent or deliberately skipped).
 * The unique key (deadline, offset, due date) is what makes reminders idempotent: a window is
 * claimed by inserting its row, so a second scheduler run or a concurrent worker can't send it
 * again. If the deadline moves, the new due date opens new windows.
 *
 * @property int $id
 * @property int $procurement_deadline_id
 * @property string $offset_key
 * @property Carbon $deadline_due_at
 * @property string $outcome
 * @property Carbon $created_at
 */
class Reminder extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'procurement_reminders';

    protected $fillable = ['procurement_deadline_id', 'offset_key', 'deadline_due_at', 'outcome'];

    protected function casts(): array
    {
        return ['deadline_due_at' => 'datetime', 'created_at' => 'datetime'];
    }

    /** @return BelongsTo<Deadline, $this> */
    public function deadline(): BelongsTo
    {
        return $this->belongsTo(Deadline::class, 'procurement_deadline_id');
    }
}

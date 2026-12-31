<?php

namespace App\Modules\Procurement\Models;

use App\Modules\Identity\Models\User;
use App\Modules\Procurement\Concerns\StoresInstantsInAppTimezone;
use App\Modules\Procurement\Enums\DeadlineKind;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Carbon;

/**
 * A dated obligation from any procurement source (spec §32): opportunity clarification and
 * submission deadlines, internal milestones, and renewal or review dates of credentials,
 * insurance, registrations and documents.
 *
 * Managed deadlines are synchronised from their source by DeadlineSync and must not be edited
 * by hand; custom ones (internal review, document preparation, partner response) are created
 * in the admin. `due_at` is a UTC instant; `timezone` is how it is displayed.
 *
 * @property int $id
 * @property string $deadlineable_type
 * @property int $deadlineable_id
 * @property DeadlineKind $kind
 * @property string $title
 * @property Carbon $due_at
 * @property string $timezone
 * @property ?int $responsible_user_id
 * @property ?list<string> $reminder_offsets
 * @property bool $is_managed
 * @property ?Carbon $completed_at
 * @property ?Carbon $cancelled_at
 * @property-read Model|null $deadlineable
 */
class Deadline extends Model
{
    use StoresInstantsInAppTimezone;

    protected $table = 'procurement_deadlines';

    protected $fillable = ['kind', 'title', 'due_at', 'timezone', 'responsible_user_id', 'reminder_offsets', 'is_managed', 'completed_at', 'cancelled_at'];

    protected function casts(): array
    {
        return [
            'kind' => DeadlineKind::class,
            'due_at' => 'datetime',
            'reminder_offsets' => 'array',
            'is_managed' => 'boolean',
            'completed_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    /** @return MorphTo<Model, $this> */
    public function deadlineable(): MorphTo
    {
        return $this->morphTo();
    }

    /** @return BelongsTo<User, $this> */
    public function responsible(): BelongsTo
    {
        return $this->belongsTo(User::class, 'responsible_user_id');
    }

    /** @return HasMany<Reminder, $this> */
    public function reminders(): HasMany
    {
        return $this->hasMany(Reminder::class, 'procurement_deadline_id');
    }

    /** @param Builder<Deadline> $q */
    public function scopeActive(Builder $q): void
    {
        $q->whereNull('completed_at')->whereNull('cancelled_at');
    }

    public function localDueAt(): string
    {
        return $this->due_at->copy()->setTimezone($this->timezone)->format('j M Y, H:i').' ('.$this->timezone.')';
    }
}

<?php

namespace App\Modules\BusinessDevelopment\Models;

use App\Modules\Audit\Concerns\Auditable;
use App\Modules\BusinessDevelopment\Enums\Priority;
use App\Modules\BusinessDevelopment\Enums\TaskStatus;
use App\Modules\Identity\Models\User;
use App\Modules\Notifications\NotificationCentre;
use App\Modules\Notifications\NotificationType;
use App\Modules\Notifications\Remindable;
use App\Modules\Procurement\Concerns\StoresInstantsInAppTimezone;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Carbon;

/**
 * An internal follow-up task (spec §18). The due time is a UTC instant plus the timezone it was
 * set in. "Overdue" is calculated (open and past due), never stored. Reminders come from the
 * shared deadline engine (TaskDeadlines → procurement_deadlines, ADR-041).
 *
 * @property int $id
 * @property string $title
 * @property ?string $description
 * @property ?int $assigned_to
 * @property ?string $taskable_type
 * @property ?int $taskable_id
 * @property Carbon $due_at
 * @property string $due_timezone
 * @property Priority $priority
 * @property TaskStatus $status
 * @property ?array<int,string> $reminder_offsets
 * @property ?Carbon $completed_at
 * @property ?int $completed_by
 * @property ?string $completion_notes
 * @property bool $is_fixture
 * @property-read ?User $assignee
 */
class CrmTask extends Model implements Remindable
{
    // Times are stored as UTC instants whatever timezone they were entered in (Sprint 4 concern).
    use Auditable, StoresInstantsInAppTimezone;

    protected $table = 'crm_tasks';

    protected $fillable = ['title', 'description', 'assigned_to', 'taskable_type', 'taskable_id', 'due_at', 'due_timezone', 'priority', 'reminder_offsets'];

    protected function casts(): array
    {
        return [
            'priority' => Priority::class,
            'status' => TaskStatus::class,
            'due_at' => 'datetime',
            'reminder_offsets' => 'array',
            'completed_at' => 'datetime',
            'is_fixture' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (CrmTask $t) {
            $t->status ??= TaskStatus::Pending;
            $t->created_by ??= auth()->id();
        });
    }

    /** @return BelongsTo<User, $this> */
    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    /** @return MorphTo<Model, $this> */
    public function taskable(): MorphTo
    {
        return $this->morphTo();
    }

    public function isOpen(): bool
    {
        return in_array($this->status, [TaskStatus::Pending, TaskStatus::InProgress], true);
    }

    public function isOverdue(?Carbon $now = null): bool
    {
        return $this->isOpen() && $this->due_at->lt($now ?? now());
    }

    /** @param Builder<CrmTask> $q */
    public function scopeOpen(Builder $q): void
    {
        $q->whereIn('status', [TaskStatus::Pending->value, TaskStatus::InProgress->value]);
    }

    /** @param Builder<CrmTask> $q */
    public function scopeOverdue(Builder $q): void
    {
        $q->open()->where('due_at', '<', now());
    }

    /** Due date shown in the timezone it was set in, e.g. "5 Jan 2027, 17:00 (Europe/London)". */
    public function dueLabel(): string
    {
        return $this->due_at->copy()->setTimezone($this->due_timezone)->format('j M Y, H:i').' ('.$this->due_timezone.')';
    }

    public function reminderIsActive(): bool
    {
        return $this->isOpen();
    }

    public function reminderRecipients(): array
    {
        $assignee = $this->assignee;

        return $assignee !== null && $assignee->is_active ? [$assignee] : [];
    }

    public function reminderType(): NotificationType
    {
        return NotificationType::TaskDue;
    }

    public function reminderUrl(): string
    {
        return NotificationCentre::adminUrl("business-development/tasks/{$this->id}/edit");
    }
}

<?php

namespace App\Modules\BusinessDevelopment;

use App\Modules\BusinessDevelopment\Enums\TaskStatus;
use App\Modules\BusinessDevelopment\Models\CrmTask;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Permission;
use App\Modules\Procurement\DeadlineSync;
use App\Modules\Procurement\Enums\DeadlineKind;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * Follow-up tasks (spec §18). Reminders reuse the shared deadline engine (ADR-041): every open
 * task has one managed deadline, cancelled or completed with the task, so reminders stop.
 */
class TaskService
{
    public function __construct(private readonly DeadlineSync $deadlines) {}

    /** @param array<string,mixed> $attributes */
    public function create(User $actor, array $attributes, ?Model $related = null): CrmTask
    {
        $assignee = isset($attributes['assigned_to']) ? User::query()->find($attributes['assigned_to']) : $actor;
        if (! $actor->canDo(Permission::CrmTasksManage) && $assignee?->id !== $actor->id) {
            throw new AuthorizationException('You can only create tasks for yourself.');
        }
        if ($assignee !== null && ! $assignee->is_active) {
            throw ValidationException::withMessages(['assigned_to' => 'That user is not active.']);
        }
        $tz = (string) ($attributes['due_timezone'] ?? 'Europe/London');
        if (! ($attributes['due_at'] ?? null) instanceof \DateTimeInterface) {
            $attributes['due_at'] = Carbon::parse((string) ($attributes['due_at'] ?? ''), $tz);
        }
        $task = new CrmTask;
        $task->fill($attributes + ['due_timezone' => $tz]);
        $task->assigned_to = $assignee?->id;
        if ($related !== null) {
            $task->taskable_type = $related->getMorphClass();
            $task->taskable_id = (int) $related->getKey();
        }
        $task->save();
        $this->sync($task);
        if ($assignee !== null && $assignee->id !== $actor->id) {
            app(CrmNotifications::class)->taskAssigned($task);
        }

        return $task;
    }

    public function complete(CrmTask $task, User $actor, ?string $notes = null): void
    {
        $this->authoriseOwnerOrManager($task, $actor);
        if (! $task->isOpen()) {
            throw ValidationException::withMessages(['status' => 'This task is already closed.']);
        }
        $task->forceFill(['status' => TaskStatus::Completed, 'completed_at' => now(), 'completed_by' => $actor->id, 'completion_notes' => $notes])->save();
        $this->sync($task);
    }

    public function cancel(CrmTask $task, User $actor, string $reason): void
    {
        $this->authoriseOwnerOrManager($task, $actor);
        if (blank($reason)) {
            throw ValidationException::withMessages(['reason' => 'Give a reason for cancelling.']);
        }
        $task->forceFill(['status' => TaskStatus::Cancelled, 'completion_notes' => $reason])->save();
        $this->sync($task);
    }

    public function start(CrmTask $task, User $actor): void
    {
        $this->authoriseOwnerOrManager($task, $actor);
        if ($task->status !== TaskStatus::Pending) {
            throw ValidationException::withMessages(['status' => 'Only pending tasks can be started.']);
        }
        $task->forceFill(['status' => TaskStatus::InProgress])->save();
    }

    /** Keeps the task's deadline (and so its reminders) in step with the task. */
    public function sync(CrmTask $task): void
    {
        $this->deadlines->sync($task, DeadlineKind::TaskDue, $task->due_at, $task->due_timezone, "Task: {$task->title}",
            $task->assigned_to, cancel: $task->status === TaskStatus::Cancelled, complete: $task->status === TaskStatus::Completed,
            offsets: $task->reminder_offsets ?: ['1d', '1h']);
    }

    public function canEdit(CrmTask $task, User $actor): bool
    {
        return $actor->canDo(Permission::CrmTasksManage) || $task->assigned_to === $actor->id;
    }

    private function authoriseOwnerOrManager(CrmTask $task, User $actor): void
    {
        if (! $this->canEdit($task, $actor)) {
            throw new AuthorizationException('You can only update your own tasks.');
        }
    }
}

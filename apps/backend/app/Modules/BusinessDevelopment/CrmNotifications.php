<?php

namespace App\Modules\BusinessDevelopment;

use App\Modules\BusinessDevelopment\Models\CrmTask;
use App\Modules\BusinessDevelopment\Models\Lead;
use App\Modules\Enquiries\Models\Enquiry;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Permission;
use App\Modules\Notifications\NotificationCentre;
use App\Modules\Notifications\NotificationType;
use Illuminate\Support\Carbon;

/**
 * CRM notifications (spec §34). Only events that need someone's attention notify; routine edits
 * don't. Every call carries a dedupe key, so repeats are harmless.
 */
class CrmNotifications
{
    public function __construct(private readonly NotificationCentre $centre) {}

    public function enquiryReceived(Enquiry $e): void
    {
        $users = User::query()->active()->get()->filter(fn (User $u) => $u->canDo(Permission::EnquiriesView));
        $this->centre->send($users, NotificationType::EnquiryNew, "New enquiry {$e->reference}", $e->category->label(),
            NotificationCentre::adminUrl("enquiries/{$e->id}"), "enquiry:{$e->id}");
    }

    public function leadAssigned(Lead $lead, ?User $actor = null): void
    {
        $lead->loadMissing('assignee');
        if ($lead->assignee === null || $lead->assignee->id === $actor?->id) {
            return;
        }
        $this->centre->send([$lead->assignee], NotificationType::LeadAssigned, "Lead assigned: {$lead->reference}", $lead->title,
            NotificationCentre::adminUrl("business-development/leads/{$lead->id}"), "lead:{$lead->id}:assigned:{$lead->assigned_to}");
    }

    public function taskAssigned(CrmTask $task): void
    {
        $task->loadMissing('assignee');
        if ($task->assignee === null) {
            return;
        }
        $this->centre->send([$task->assignee], NotificationType::TaskAssigned, "Task assigned: {$task->title}", 'Due '.$task->dueLabel(),
            NotificationCentre::adminUrl("business-development/tasks/{$task->id}/edit"), "task:{$task->id}:assigned:{$task->assigned_to}");
    }

    /**
     * Notifies assignees of overdue tasks: once per task and due date, however often it runs.
     *
     * @return int notifications created
     */
    public function overdueTasks(?Carbon $now = null): int
    {
        $count = 0;
        CrmTask::query()->open()->where('due_at', '<', $now ?? now())->whereNotNull('assigned_to')->with('assignee')
            ->orderBy('id')->each(function (CrmTask $t) use (&$count) {
                $count += $this->centre->send([$t->assignee], NotificationType::TaskOverdue, "Overdue: {$t->title}", 'Was due '.$t->dueLabel(),
                    NotificationCentre::adminUrl("business-development/tasks/{$t->id}/edit"), "task:{$t->id}:overdue:".$t->due_at->timestamp);
            });

        return $count;
    }
}

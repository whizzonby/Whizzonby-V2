<?php

namespace App\Modules\Notifications;

use App\Modules\Identity\Models\User;

/**
 * A record whose dates the shared deadline engine reminds people about (ADR-041). Sprint 4
 * procurement records keep their own email reminders; Sprint 5 records (tasks, contracts,
 * proposals, partnerships) implement this and are reminded through the notification centre.
 */
interface Remindable
{
    /** False for completed, cancelled, closed or archived work: no reminder is sent. */
    public function reminderIsActive(): bool;

    /** @return list<User> */
    public function reminderRecipients(): array;

    public function reminderType(): NotificationType;

    /** Admin URL of the record. */
    public function reminderUrl(): string;
}

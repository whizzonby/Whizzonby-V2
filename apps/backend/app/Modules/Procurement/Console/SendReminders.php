<?php

namespace App\Modules\Procurement\Console;

use App\Modules\Procurement\ReminderEngine;
use Illuminate\Console\Command;

/** Sends due deadline reminders (scheduled every 15 minutes). Idempotent: see ReminderEngine. */
class SendReminders extends Command
{
    protected $signature = 'procurement:reminders';

    protected $description = 'Send procurement deadline, renewal and review reminders that have fallen due';

    public function handle(ReminderEngine $engine): int
    {
        $result = $engine->run();
        $this->info("Reminders sent: {$result['sent']}; earlier windows skipped: {$result['skipped']}.");

        return self::SUCCESS;
    }
}

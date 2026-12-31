<?php

namespace App\Modules\BusinessDevelopment\Console;

use App\Modules\BusinessDevelopment\CrmNotifications;
use App\Modules\Commercial\ContractWorkflow;
use App\Modules\Commercial\ProposalWorkflow;
use App\Modules\Commercial\QuotationWorkflow;
use App\Modules\Notifications\NotificationCentre;
use Illuminate\Console\Command;

/**
 * Scheduled CRM and commercial housekeeping (Sprint 5). Safe to run repeatedly:
 * - overdue-task notifications are deduplicated per task and due date;
 * - proposals and quotations past their validity date become Expired;
 * - contracts past their end date become Expired (never renewed automatically);
 * - read notifications are pruned after the proposed retention period.
 *
 *   php artisan crm:refresh [--notify-only]
 */
class CrmRefresh extends Command
{
    protected $signature = 'crm:refresh {--notify-only : Only send overdue-task notifications}';

    protected $description = 'Overdue-task notifications, commercial expiry and notification retention';

    public function handle(CrmNotifications $notifications, ProposalWorkflow $proposals, QuotationWorkflow $quotations, ContractWorkflow $contracts, NotificationCentre $centre): int
    {
        $overdue = $notifications->overdueTasks();
        $this->line("Overdue-task notifications: {$overdue}");
        if ($this->option('notify-only')) {
            return self::SUCCESS;
        }
        $this->line('Proposals expired: '.$proposals->expireOverdue());
        $this->line('Quotations expired: '.$quotations->expireOverdue());
        $this->line('Contracts expired: '.$contracts->expireEnded());
        $this->line('Notifications pruned: '.$centre->prune());

        return self::SUCCESS;
    }
}

<?php

use App\Modules\Audit\Models\AuditLog;
use Illuminate\Support\Facades\Schedule;

/*
| Scheduled tasks. In Docker the `scheduler` service runs `php artisan schedule:work`.
| In production, a single cron entry runs `php artisan schedule:run` every minute.
*/

// Prune audit logs older than AUDIT_LOG_RETENTION_DAYS (default 730 days).
Schedule::command('model:prune', ['--model' => [AuditLog::class]])->dailyAt('02:30')->onOneServer();

// Expired password reset tokens.
Schedule::command('auth:clear-resets')->hourly();

// Enquiry personal-data retention (IP hashes, spam, expired enquiries).
Schedule::command('enquiries:prune')->dailyAt('03:00')->onOneServer();

// Sprint 4: procurement. Reminders are idempotent, so overlapping or repeated runs are harmless.
Schedule::command('procurement:reminders')->everyFifteenMinutes()->withoutOverlapping()->onOneServer();
Schedule::command('procurement:refresh')->dailyAt('01:15')->onOneServer();
Schedule::command('procurement:prune')->dailyAt('03:15')->onOneServer();

// Sprint 5: CRM and commercial. Overdue-task notifications are deduplicated, so frequent runs are harmless.
Schedule::command('crm:refresh --notify-only')->everyFifteenMinutes()->withoutOverlapping()->onOneServer();
Schedule::command('crm:refresh')->dailyAt('01:30')->onOneServer();

// Sprint 6: scheduled article publication (idempotent).
Schedule::command('insights:publish-scheduled')->everyMinute()->withoutOverlapping();

// Sprint 6: analytics daily aggregation and raw-event pruning (ADR-050).
Schedule::command('analytics:aggregate')->dailyAt('00:20')->onOneServer();

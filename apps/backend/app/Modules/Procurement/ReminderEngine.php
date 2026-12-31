<?php

namespace App\Modules\Procurement;

use App\Modules\Identity\Models\User;
use App\Modules\Identity\Permission;
use App\Modules\Notifications\NotificationCentre;
use App\Modules\Notifications\NotificationType;
use App\Modules\Notifications\Remindable;
use App\Modules\Procurement\Enums\DeadlineKind;
use App\Modules\Procurement\Models\Deadline;
use App\Modules\Procurement\Models\Opportunity;
use App\Modules\Procurement\Models\OpportunityRequirement;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Sends deadline reminders (spec §32), run every 15 minutes by the scheduler.
 *
 * For each active, future deadline it works out which reminder windows (e.g. 30d, 14d, 7d, 3d,
 * 24h) have opened. Only the **latest** open window is sent; earlier windows that opened while
 * nothing was sent (for example a deadline added 5 days before it falls due) are recorded as
 * skipped, so people get one timely reminder rather than a burst of stale ones.
 *
 * Idempotency: a window is claimed by inserting its row into procurement_reminders under a
 * unique key (deadline, window, due date). Whoever inserts the row sends the email; a second
 * run, or a concurrent worker, inserts nothing and sends nothing. If the due date moves, the
 * windows for the new date are new rows. The email job itself is also idempotent.
 *
 * Archived, cancelled, completed or closed work never gets a reminder: those deadlines are
 * filtered out here and also re-checked against their source.
 */
class ReminderEngine
{
    public function __construct(private readonly ProcurementMessages $messages) {}

    /** @return array{sent:int,skipped:int} */
    public function run(?Carbon $now = null): array
    {
        $now ??= now();
        $sent = 0;
        $skipped = 0;

        Deadline::query()->active()->where('due_at', '>', $now)
            ->where('due_at', '<=', $now->copy()->addDays($this->maxDays()))
            ->with('deadlineable')->orderBy('id')
            ->each(function (Deadline $d) use ($now, &$sent, &$skipped) {
                if (! $this->sourceIsActive($d)) {
                    return;
                }
                $open = $this->openWindows($d, $now);
                if ($open === []) {
                    return;
                }
                $latest = array_pop($open); // smallest offset, i.e. the most recent window
                foreach ($open as $key) {
                    $skipped += $this->claim($d, $key, 'skipped');
                }
                if ($this->claim($d, $latest, 'sent') === 1) {
                    $reminderId = (int) DB::table('procurement_reminders')->where([
                        'procurement_deadline_id' => $d->id, 'offset_key' => $latest, 'deadline_due_at' => $d->due_at,
                    ])->value('id');
                    $this->deliver($d, $this->describe($d, $now), $reminderId);
                    $sent++;
                }
            });

        return ['sent' => $sent, 'skipped' => $skipped];
    }

    /** @return list<string> open windows, largest offset first */
    public function openWindows(Deadline $d, Carbon $now): array
    {
        $offsets = $d->reminder_offsets ?: (array) config('whizzonby.procurement.reminder_offsets');
        $parsed = [];
        foreach ($offsets as $key) {
            $minutes = self::minutes((string) $key);
            if ($minutes !== null) {
                $parsed[(string) $key] = $minutes;
            }
        }
        arsort($parsed);

        return array_keys(array_filter($parsed, fn (int $m) => $now->gte($d->due_at->copy()->subMinutes($m))));
    }

    public static function minutes(string $key): ?int
    {
        if (! preg_match('/^(\d{1,3})([dh])$/', $key, $m)) {
            return null;
        }

        return (int) $m[1] * ($m[2] === 'd' ? 1440 : 60);
    }

    private function maxDays(): int
    {
        $max = 0;
        foreach ((array) config('whizzonby.procurement.reminder_offsets') as $key) {
            $max = max($max, (int) ceil((self::minutes((string) $key) ?? 0) / 1440));
        }

        return max($max, 90); // per-deadline overrides may look further ahead
    }

    private function claim(Deadline $d, string $key, string $outcome): int
    {
        return DB::table('procurement_reminders')->insertOrIgnore([
            'procurement_deadline_id' => $d->id,
            'offset_key' => $key,
            'deadline_due_at' => $d->due_at,
            'outcome' => $outcome,
            'created_at' => now(),
        ]);
    }

    /**
     * Sprint 4 sources keep their emails and also appear in the notification centre; Sprint 5
     * sources (Remindable) are delivered through the notification centre only (ADR-041).
     */
    private function deliver(Deadline $d, string $offsetLabel, int $reminderId): void
    {
        $source = $d->deadlineable;
        $centre = app(NotificationCentre::class);
        $body = "{$d->kind->label()}, due {$offsetLabel}: {$d->localDueAt()}";
        if ($source instanceof Remindable) {
            $centre->send($source->reminderRecipients(), $source->reminderType(), $d->title, $body, $source->reminderUrl(), "reminder:{$reminderId}");

            return;
        }
        $recipients = $this->recipients($d);
        foreach ($recipients as $user) {
            $this->messages->reminder($d, $offsetLabel, $user, $reminderId);
        }
        $type = match ($d->kind) {
            DeadlineKind::CredentialRenewal, DeadlineKind::InsuranceRenewal, DeadlineKind::RegistrationRenewal => NotificationType::ProcurementRenewal,
            DeadlineKind::PolicyReview, DeadlineKind::DocumentExpiry => NotificationType::DocumentApproval,
            default => NotificationType::TenderDeadline,
        };
        $centre->send($recipients, $type, $d->title, $body, NotificationCentre::adminUrl('procurement/deadlines'), "reminder:{$reminderId}");
    }

    private function sourceIsActive(Deadline $d): bool
    {
        $source = $d->deadlineable;

        return match (true) {
            $source === null => false,
            $source instanceof Remindable => $source->reminderIsActive(),
            $source instanceof Opportunity => ! $source->isClosed(),
            $source instanceof OpportunityRequirement => ! $source->opportunity->isClosed(),
            default => true,
        };
    }

    /** @return list<User> */
    private function recipients(Deadline $d): array
    {
        $responsible = $d->responsible;
        if ($responsible !== null && $responsible->is_active) {
            return [$responsible];
        }

        $permission = $d->deadlineable instanceof Opportunity || $d->deadlineable instanceof OpportunityRequirement
            ? Permission::OpportunitiesManage : Permission::ProcurementManage;

        return $this->messages->usersWith($permission)->all();
    }

    private function describe(Deadline $d, Carbon $now): string
    {
        $hours = (int) floor($now->diffInMinutes($d->due_at) / 60);

        return $hours < 48 ? "in {$hours} hours" : 'in '.(int) floor($hours / 24).' days';
    }
}

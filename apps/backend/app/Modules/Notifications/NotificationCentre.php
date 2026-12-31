<?php

namespace App\Modules\Notifications;

use App\Modules\Identity\Models\User;
use App\Modules\Notifications\Mail\InternalNotificationMail;
use Filament\Actions\Action;
use Filament\Notifications\DatabaseNotification;
use Filament\Notifications\Notification as FilamentNotification;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

/**
 * The internal notification centre (spec §34, ADR-041).
 *
 * - In-app notifications are stored in Laravel's notifications table in Filament's format, so
 *   the panel's bell shows them with read/unread state and a link to the related record.
 * - Deduplication: each notification carries a key; a unique index on (user, key) means the same
 *   event never notifies the same person twice, whatever retries or concurrent runs happen.
 * - Preferences: per user and type (in-app default on, email default off).
 * - Email is queued to the user's own address (staff only, never external recipients).
 * - Inactive users are never notified.
 */
class NotificationCentre
{
    /**
     * @param  iterable<mixed>  $users  users to notify (anything else, and inactive users, are skipped)
     * @return int number of new in-app notifications
     */
    public function send(iterable $users, NotificationType $type, string $title, ?string $body, ?string $url, string $dedupeKey): int
    {
        $created = 0;
        $seen = [];
        foreach ($users as $user) {
            if (! $user instanceof User || ! $user->is_active || isset($seen[$user->id])) {
                continue;
            }
            $seen[$user->id] = true;
            [$inApp, $email] = $this->preferences($user, $type);
            $key = mb_substr($type->value.':'.$dedupeKey, 0, 191);
            $isNew = $this->storeInApp($user, $type, $title, $body, $url, $key, $inApp);
            if (! $isNew) {
                continue; // already notified for this event: no second email either
            }
            $created += $inApp ? 1 : 0;
            if ($email && filled($user->email)) {
                Mail::to($user->email)->queue(new InternalNotificationMail($title, $body, $url));
            }
        }

        return $created;
    }

    /** @return array{0:bool,1:bool} [in-app, email] */
    public function preferences(User $user, NotificationType $type): array
    {
        $p = NotificationPreference::query()->where('user_id', $user->id)->where('type', $type->value)->first();

        return [$p->in_app ?? true, $p->email ?? false];
    }

    /**
     * Inserts the notification under its dedupe key. When the user turned in-app off, a read
     * placeholder still claims the key (so email is not repeated) but never shows as unread.
     */
    private function storeInApp(User $user, NotificationType $type, string $title, ?string $body, ?string $url, string $key, bool $inApp): bool
    {
        $notification = FilamentNotification::make()->title($title)->body($body)->icon($type->icon());
        if ($url !== null) {
            $notification->actions([Action::make('open')->label('Open')->url($url)->markAsRead()]);
        }
        $data = $notification->getDatabaseMessage();
        $data['notification_type'] = $type->value;
        $now = Carbon::now();

        return DB::table('notifications')->insertOrIgnore([
            'id' => (string) Str::uuid(),
            'type' => DatabaseNotification::class,
            'notifiable_type' => $user->getMorphClass(),
            'notifiable_id' => $user->id,
            'data' => json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'dedupe_key' => $key,
            'read_at' => $inApp ? null : $now,
            'created_at' => $now,
            'updated_at' => $now,
        ]) === 1;
    }

    /**
     * Retention (proposed, pending owner review): read notifications are deleted after 180 days,
     * unread ones after 365.
     *
     * @return int deleted rows
     */
    public function prune(?Carbon $now = null): int
    {
        $now ??= now();

        return DB::table('notifications')->where(fn ($q) => $q
            ->where(fn ($r) => $r->whereNotNull('read_at')->where('read_at', '<', $now->copy()->subDays((int) config('whizzonby.notifications.read_retention_days', 180))))
            ->orWhere('created_at', '<', $now->copy()->subDays((int) config('whizzonby.notifications.unread_retention_days', 365))))
            ->delete();
    }

    public static function adminUrl(string $path): string
    {
        return rtrim((string) config('app.url'), '/').'/'.trim((string) config('whizzonby.admin.path', 'admin'), '/').'/'.ltrim($path, '/');
    }
}

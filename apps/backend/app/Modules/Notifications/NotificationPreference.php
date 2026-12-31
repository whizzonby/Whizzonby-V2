<?php

namespace App\Modules\Notifications;

use Illuminate\Database\Eloquent\Model;

/**
 * A user's choice for one notification type. No row means the default (in-app on, email off).
 *
 * @property int $user_id
 * @property NotificationType $type
 * @property bool $in_app
 * @property bool $email
 */
class NotificationPreference extends Model
{
    protected $fillable = ['user_id', 'type', 'in_app', 'email'];

    protected function casts(): array
    {
        return ['type' => NotificationType::class, 'in_app' => 'boolean', 'email' => 'boolean'];
    }
}

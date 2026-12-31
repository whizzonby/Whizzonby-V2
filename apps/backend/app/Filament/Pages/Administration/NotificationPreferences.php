<?php

namespace App\Filament\Pages\Administration;

use App\Modules\Notifications\NotificationPreference;
use App\Modules\Notifications\NotificationType;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;

/**
 * Administration → My notifications (spec §34). Each user chooses, per notification type, whether
 * it appears in the admin bell and whether an email copy goes to their own address. Defaults:
 * in-app on, email off.
 */
class NotificationPreferences extends Page
{
    protected string $view = 'filament.pages.administration.notification-preferences';

    protected static string|\UnitEnum|null $navigationGroup = 'Administration';

    protected static ?int $navigationSort = 90;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBellAlert;

    protected static ?string $navigationLabel = 'My notifications';

    protected static ?string $slug = 'my-notifications';

    /** @var array<string, array{in_app:bool, email:bool}> */
    public array $prefs = [];

    public function mount(): void
    {
        $saved = NotificationPreference::query()->where('user_id', auth()->id())->get()->keyBy(fn ($p) => $p->type->value);
        foreach (NotificationType::cases() as $type) {
            $p = $saved->get($type->value);
            $this->prefs[$type->value] = ['in_app' => $p->in_app ?? true, 'email' => $p->email ?? false];
        }
    }

    public function save(): void
    {
        foreach (NotificationType::cases() as $type) {
            $row = $this->prefs[$type->value] ?? ['in_app' => true, 'email' => false];
            NotificationPreference::query()->updateOrCreate(
                ['user_id' => auth()->id(), 'type' => $type->value],
                ['in_app' => (bool) $row['in_app'], 'email' => (bool) $row['email']],
            );
        }
        Notification::make()->title('Notification preferences saved')->success()->send();
    }

    /** @return array<string,mixed> */
    protected function getViewData(): array
    {
        return ['types' => NotificationType::cases()];
    }
}

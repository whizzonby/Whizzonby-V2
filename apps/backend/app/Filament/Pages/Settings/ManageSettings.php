<?php

namespace App\Filament\Pages\Settings;

use App\Modules\Identity\Permission;
use App\Modules\Settings\Models\SiteSetting;
use App\Modules\Settings\SettingsRegistry;
use App\Modules\Settings\SettingStatus;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\DB;

/**
 * Shared base for the settings pages. Each setting has three parts:
 *   - value (needs settings.update)
 *   - "Verified" and "Show on public website" (need settings.verify)
 *
 * A setting reaches the public API only when it is verified AND public AND publishable
 * in SettingsRegistry. Changing a value removes its verification automatically.
 *
 * @property-read Schema $form
 */
abstract class ManageSettings extends Page
{
    protected static string|\UnitEnum|null $navigationGroup = 'Settings';

    /** @var list<string> */
    protected static array $groups = [];

    /** @var array<string, mixed> */
    public ?array $data = [];

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->can(Permission::SettingsView->value);
    }

    protected static function canUpdate(): bool
    {
        return (bool) auth()->user()?->can(Permission::SettingsUpdate->value);
    }

    protected static function canVerify(): bool
    {
        return (bool) auth()->user()?->can(Permission::SettingsVerify->value);
    }

    /** @var array<string, string> current status per "group.key", shown next to each field */
    public array $statuses = [];

    public function mount(): void
    {
        $existing = SiteSetting::query()->whereIn('group', static::$groups)->get()->keyBy(fn ($s) => "{$s->group}.{$s->key}");
        $state = [];
        $this->statuses = [];

        foreach ($this->definitions() as $id => $def) {
            $s = $existing->get($id);
            $this->statuses[$id] = ($s?->status() ?? SettingStatus::NotSet)->value;
            $state[$def['group']][$def['key']] = [
                'value' => $s?->value,
                'is_verified' => (bool) $s?->is_verified,
                'is_public' => (bool) $s?->is_public,
            ];
        }

        $this->form->fill($state);
    }

    /** @return array<string, array<string,mixed>> */
    protected function definitions(): array
    {
        return array_filter(SettingsRegistry::definitions(), fn ($d) => in_array($d['group'], static::$groups, true));
    }

    public function form(Schema $schema): Schema
    {
        $sections = [];
        foreach (static::$groups as $group) {
            $fields = [];
            foreach ($this->definitions() as $def) {
                if ($def['group'] !== $group) {
                    continue;
                }
                $fields[] = $this->settingField($def);
            }
            $sections[] = Section::make(SettingsRegistry::GROUPS[$group])->schema($fields);
        }

        return $schema->statePath('data')->components([
            Callout::make('Only publish information you have verified')
                ->description('Settings stay off the public website until someone with the verify permission marks them as verified and public. Editing a value removes its verification immediately, and a changed value can only be verified in a separate, later save, after it has been reviewed. Never enter placeholder registration numbers, addresses or contact details.')
                ->info(),
            Callout::make(fn () => $this->needsReverificationCount().' setting(s) changed since they were verified')
                ->description('These values are no longer published. Review each one marked "needs re-verification", then turn on Verified and save again.')
                ->danger()
                ->visible(fn () => $this->needsReverificationCount() > 0),
            ...$sections,
        ]);
    }

    /** @param array<string,mixed> $def */
    private function settingField(array $def): Grid
    {
        $path = "{$def['group']}.{$def['key']}";
        $input = match ($def['type']) {
            'textarea' => Textarea::make("{$path}.value")->rows(3),
            'email' => TextInput::make("{$path}.value")->email(),
            'tel' => TextInput::make("{$path}.value")->tel(),
            'url' => TextInput::make("{$path}.value")->url()->rule('starts_with:https://'),
            default => TextInput::make("{$path}.value"),
        };

        $statusFor = fn () => SettingStatus::from($this->statuses[$path] ?? SettingStatus::NotSet->value);

        $input->label($def['label'])
            ->helperText($def['help'] ?? null)
            ->hint(fn () => $statusFor()->label())
            ->hintColor(fn () => $statusFor()->color())
            ->hintIcon(fn () => match ($statusFor()) {
                SettingStatus::Published => Heroicon::OutlinedGlobeAlt,
                SettingStatus::NeedsReverification => Heroicon::OutlinedExclamationTriangle,
                SettingStatus::VerifiedNotPublic, SettingStatus::VerifiedInternal => Heroicon::OutlinedCheckBadge,
                default => null,
            })
            ->maxLength($def['max'] ?? 255)
            ->disabled(! static::canUpdate())
            ->columnSpan(['md' => 2]);

        // Every key can be verified (internal keys such as email recipients are only used once
        // verified). Only publishable keys can be shown publicly.
        $controls = [
            Toggle::make("{$path}.is_verified")->label('Verified')->disabled(! static::canVerify())
                ->helperText('Turn on only after checking the saved value against an authoritative source.'),
        ];
        if ($def['publishable']) {
            $controls[] = Toggle::make("{$path}.is_public")->label('Show on public website')->disabled(! static::canVerify())
                ->helperText('Shown only while the value is also verified.');
        }

        return Grid::make(['md' => 3])->schema([
            $input,
            Grid::make(1)->schema($controls)->columnSpan(['md' => 1]),
        ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Form::make([EmbeddedSchema::make('form')])
                ->id('form')
                ->livewireSubmitHandler('save')
                ->footer([
                    Actions::make([
                        Action::make('save')->label('Save settings')->submit('save')->visible(static::canUpdate() || static::canVerify()),
                    ]),
                ]),
        ]);
    }

    public function save(): void
    {
        abort_unless(static::canUpdate() || static::canVerify(), 403);

        $state = $this->form->getState();
        $canUpdate = static::canUpdate();
        $canVerify = static::canVerify();

        /** @var list<string> $reset labels of facts whose verification was removed by this save */
        $reset = [];
        /** @var list<string> $verificationIgnored labels where "Verified" was ticked on a value changed in this save */
        $verificationIgnored = [];

        DB::transaction(function () use ($state, $canUpdate, $canVerify, &$reset, &$verificationIgnored) {
            foreach ($this->definitions() as $def) {
                $incoming = $state[$def['group']][$def['key']] ?? [];
                $setting = SiteSetting::query()->firstOrNew(['group' => $def['group'], 'key' => $def['key']]);
                $wasVerified = $setting->exists && $setting->is_verified;

                if ($canUpdate && array_key_exists('value', $incoming)) {
                    $value = is_string($incoming['value']) ? trim($incoming['value']) : $incoming['value'];
                    $setting->value = $value === '' ? null : $value;
                }
                $valueChanged = ! $setting->exists ? filled($setting->value) : $setting->isDirty('value');

                if ($canVerify) {
                    $wantsVerified = (bool) ($incoming['is_verified'] ?? false) && filled($setting->value);
                    // A new or changed value is never verified in the same save (it needs review first).
                    $setting->is_verified = $wantsVerified && ! $valueChanged;
                    if ($wantsVerified && $valueChanged && ! $wasVerified) {
                        $verificationIgnored[] = $def['label'];
                    }
                    if ($def['publishable']) {
                        $setting->is_public = (bool) ($incoming['is_public'] ?? false);
                    }
                }

                if ($wasVerified && $valueChanged) {
                    $reset[] = $def['label'];
                }

                if (! $setting->exists && blank($setting->value) && ! $setting->is_public) {
                    continue; // don't create empty rows
                }

                $setting->updated_by = auth()->id();
                if ($setting->isDirty()) {
                    $setting->save();
                }
            }
        });

        $this->mount();

        Notification::make()->title('Settings saved')->success()->send();

        if ($reset !== []) {
            Notification::make()
                ->title('Verification removed for '.count($reset).' changed value(s)')
                ->body('These are no longer published until they are reviewed and verified again: '.implode(', ', $reset).'.')
                ->danger()->persistent()->send();
        }
        if ($verificationIgnored !== []) {
            Notification::make()
                ->title('New values saved as unverified')
                ->body('A value cannot be verified in the same save that enters or changes it. Review and verify it in a separate step: '.implode(', ', $verificationIgnored).'.')
                ->warning()->persistent()->send();
        }
    }

    public function needsReverificationCount(): int
    {
        return count(array_filter($this->statuses, fn (string $s) => $s === SettingStatus::NeedsReverification->value));
    }
}

<?php

namespace App\Filament\Resources\Users;

use App\Modules\Audit\AuditLogger;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Policies\UserPolicy;
use App\Modules\Identity\Role as SystemRole;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rules\Password;

class UserResource extends Resource
{
    protected static ?string $model = User::class;

    protected static ?string $slug = 'administrators';

    protected static ?string $modelLabel = 'administrator';

    protected static string|\UnitEnum|null $navigationGroup = 'Administration';

    protected static ?int $navigationSort = 10;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUsers;

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Account')->columns(2)->schema([
                TextInput::make('name')->required()->maxLength(255),
                TextInput::make('email')->email()->required()->maxLength(254)
                    ->unique(ignoreRecord: true)
                    ->dehydrateStateUsing(fn (string $state) => strtolower(trim($state))),
                TextInput::make('password')->password()->revealable()
                    ->rule(Password::defaults())
                    ->required(fn (string $operation) => $operation === 'create')
                    ->dehydrated(fn (?string $state) => filled($state))
                    ->helperText(fn (string $operation) => $operation === 'edit'
                        ? 'Leave blank to keep the current password.'
                        : 'At least 12 characters with upper and lower case, numbers and symbols. The user can change it after signing in.'),
            ]),
            Section::make('Roles')->schema([
                CheckboxList::make('roles')
                    ->relationship('roles', 'name', fn (Builder $query) => $query->whereIn('name', UserPolicy::assignableRoles(auth()->user())))
                    ->getOptionLabelFromRecordUsing(fn ($record) => SystemRole::tryFrom($record->name)?->label() ?? $record->name)
                    ->columns(2)
                    ->required()
                    ->disabled(fn (?User $record) => ! Gate::allows('assignRoles', [User::class, $record]))
                    ->helperText('Without a role, an account cannot sign in. You cannot change your own roles.'),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')->searchable()->sortable()->weight('medium')
                    ->description(fn (User $record) => $record->email),
                TextColumn::make('roles.name')->label('Roles')->badge()
                    ->formatStateUsing(fn (string $state) => SystemRole::tryFrom($state)?->label() ?? $state),
                IconColumn::make('mfa')->label('MFA')->boolean()
                    ->state(fn (User $record) => $record->hasMultiFactorEnabled()),
                IconColumn::make('is_active')->label('Active')->boolean(),
                TextColumn::make('last_login_at')->label('Last sign-in')->since()->placeholder('Never')->sortable(),
            ])
            ->filters([TernaryFilter::make('is_active')->label('Active')])
            ->recordActions([
                EditAction::make(),
                Action::make('deactivate')
                    ->icon(Heroicon::OutlinedNoSymbol)->color('danger')
                    ->requiresConfirmation()
                    ->modalDescription('The administrator is signed out of every session and can no longer sign in. Their audit history is kept.')
                    ->visible(fn (User $record) => $record->is_active && Gate::allows('deactivate', $record))
                    ->action(fn (User $record) => self::setActive($record, false)),
                Action::make('activate')
                    ->icon(Heroicon::OutlinedCheckCircle)->color('success')
                    ->requiresConfirmation()
                    ->visible(fn (User $record) => ! $record->is_active && Gate::allows('deactivate', $record))
                    ->action(fn (User $record) => self::setActive($record, true)),
                Action::make('resetMfa')
                    ->label('Reset MFA')->icon(Heroicon::OutlinedKey)->color('warning')
                    ->requiresConfirmation()
                    ->modalDescription('Use this only after confirming the person\'s identity, for example when they have lost their authenticator device. They will have to set up MFA again at their next sign-in.')
                    ->visible(fn (User $record) => $record->hasMultiFactorEnabled() && auth()->user()?->isSuperAdministrator() && ! auth()->user()->is($record))
                    ->action(function (User $record) {
                        $record->forceFill(['app_authentication_secret' => null, 'app_authentication_recovery_codes' => null])->saveQuietly();
                        app(AuditLogger::class)->record('auth.mfa_reset', $record, 'MFA reset by a Super Administrator');
                        Notification::make()->title('MFA has been reset')->success()->send();
                    }),
            ]);
    }

    private static function setActive(User $user, bool $active): void
    {
        DB::transaction(function () use ($user, $active) {
            $user->forceFill(['is_active' => $active, 'deactivated_at' => $active ? null : now()])->save();
            if (! $active) {
                // End every active session for this account immediately.
                DB::table(config('session.table', 'sessions'))->where('user_id', $user->id)->delete();
                $user->setRememberToken(null);
                $user->saveQuietly();
            }
        });

        Notification::make()->title($active ? 'Administrator activated' : 'Administrator deactivated')->success()->send();
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with('roles');
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListUsers::route('/'),
            'create' => Pages\CreateUser::route('/create'),
            'edit' => Pages\EditUser::route('/{record}/edit'),
        ];
    }
}

<?php

namespace App\Filament\Resources\Roles;

use App\Modules\Identity\Permission;
use App\Modules\Identity\Role as SystemRole;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Spatie\Permission\Models\Role;

/**
 * Role management. Permissions come from code (App\Modules\Identity\Permission), so
 * administrators can combine them into roles but can't invent new ones.
 */
class RoleResource extends Resource
{
    protected static ?string $model = Role::class;

    protected static string|\UnitEnum|null $navigationGroup = 'Administration';

    protected static ?string $navigationLabel = 'Roles & permissions';

    protected static ?int $navigationSort = 20;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShieldCheck;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()->schema([
                TextInput::make('name')->label('Role key')
                    ->required()->maxLength(64)
                    ->regex('/^[a-z][a-z0-9-]*$/')
                    ->unique(ignoreRecord: true)
                    ->disabled(fn (?Role $record) => $record && in_array($record->name, SystemRole::values(), true))
                    ->helperText('Lowercase with hyphens. Built-in role keys cannot be renamed.'),
                CheckboxList::make('permissions')
                    ->relationship('permissions', 'name', fn (Builder $query) => $query->where('guard_name', 'web')->orderBy('name'))
                    ->getOptionLabelFromRecordUsing(fn ($record) => Permission::tryFrom($record->name)?->label() ?? $record->name)
                    ->descriptions(collect(Permission::cases())->mapWithKeys(fn (Permission $p) => [$p->value => $p->value])->all())
                    ->columns(2)->bulkToggleable()
                    ->helperText('Only permissions for features that exist today are listed. Future modules add their own.'),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->label('Role')
                    ->formatStateUsing(fn (string $state) => SystemRole::tryFrom($state)?->label() ?? $state)
                    ->description(fn (Role $record) => in_array($record->name, SystemRole::values(), true) ? 'Built-in' : 'Custom')
                    ->weight('medium'),
                TextColumn::make('permissions_count')->counts('permissions')->label('Permissions'),
                TextColumn::make('users_count')->counts('users')->label('Accounts'),
            ])
            ->recordActions([EditAction::make(), DeleteAction::make()]);
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->where('guard_name', 'web');
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListRoles::route('/'),
            'create' => Pages\CreateRole::route('/create'),
            'edit' => Pages\EditRole::route('/{record}/edit'),
        ];
    }
}

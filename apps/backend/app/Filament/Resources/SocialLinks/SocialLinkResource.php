<?php

namespace App\Filament\Resources\SocialLinks;

use App\Modules\Identity\Permission;
use App\Modules\Settings\Models\SocialLink;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class SocialLinkResource extends Resource
{
    protected static ?string $model = SocialLink::class;

    protected static string|\UnitEnum|null $navigationGroup = 'Settings';

    protected static ?int $navigationSort = 30;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShare;

    // Social links count as company information, so they use the settings permissions.
    public static function canViewAny(): bool
    {
        return (bool) auth()->user()?->can(Permission::SettingsView->value);
    }

    public static function canCreate(): bool
    {
        return (bool) auth()->user()?->can(Permission::SettingsUpdate->value);
    }

    public static function canEdit(Model $record): bool
    {
        return static::canCreate();
    }

    public static function canDelete(Model $record): bool
    {
        return static::canCreate();
    }

    public static function form(Schema $schema): Schema
    {
        $canVerify = fn () => (bool) auth()->user()?->can(Permission::SettingsVerify->value);

        return $schema->components([
            Section::make()->columns(2)->schema([
                Select::make('platform')->options(SocialLink::PLATFORMS)->required()->native(false)
                    ->unique(ignoreRecord: true)
                    ->live()->afterStateUpdated(fn ($state, $set) => $set('label', SocialLink::PLATFORMS[$state] ?? '')),
                TextInput::make('label')->required()->maxLength(64),
                TextInput::make('url')->label('Profile URL')->required()->url()->maxLength(2048)
                    ->rule('starts_with:https://')->columnSpanFull(),
                TextInput::make('sort_order')->numeric()->default(0),
                Toggle::make('is_published')->label('Published on website')
                    ->disabled(fn () => ! $canVerify())
                    ->helperText('Only publish profiles the company owns and actively maintains. Requires the verify permission.'),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->reorderable('sort_order')->defaultSort('sort_order')
            ->columns([
                TextColumn::make('label')->weight('medium'),
                TextColumn::make('url')->color('gray')->limit(50),
                IconColumn::make('is_published')->label('Published')->boolean(),
            ])
            ->recordActions([EditAction::make(), DeleteAction::make()])
            ->emptyStateHeading('No social profiles')
            ->emptyStateDescription('None are shown on the website until they are added and published.');
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListSocialLinks::route('/'),
            'create' => Pages\CreateSocialLink::route('/create'),
            'edit' => Pages\EditSocialLink::route('/{record}/edit'),
        ];
    }
}

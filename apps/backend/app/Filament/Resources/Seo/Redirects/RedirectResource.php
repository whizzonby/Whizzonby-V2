<?php

namespace App\Filament\Resources\Seo\Redirects;

use App\Filament\Marketing\GatedByPermission;
use App\Filament\Marketing\MarketingUi;
use App\Modules\Identity\Permission;
use App\Modules\Seo\Models\Redirect;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * SEO → Redirects (spec §42, ADR-048). Internal destinations only; loops, chains, conflicts with
 * live pages and open redirects are refused on save. Legacy rows are imported inactive.
 */
class RedirectResource extends Resource
{
    use GatedByPermission;

    protected static ?string $model = Redirect::class;

    protected static ?string $slug = 'seo/redirects';

    protected static string|\UnitEnum|null $navigationGroup = MarketingUi::SEO;

    protected static ?int $navigationSort = 30;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowsRightLeft;

    protected static bool $isGloballySearchable = false;

    protected static function viewPermission(): Permission
    {
        return Permission::SeoManage;
    }

    protected static function managePermission(): Permission
    {
        return Permission::RedirectsManage;
    }

    public static function canViewAny(): bool
    {
        return MarketingUi::can(Permission::SeoManage) || MarketingUi::can(Permission::RedirectsManage);
    }

    public static function canDelete(Model $record): bool
    {
        return MarketingUi::can(Permission::RedirectsManage);
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()->columns(2)->schema([
                Callout::make('Redirects never send people off this site')->info()->columnSpanFull()
                    ->description('Destinations must be published pages here. Don\'t send every missing page to the homepage: redirect only a real moved page to its real replacement, or mark it Gone.'),
                TextInput::make('source_path')->label('From (old address)')->required()->maxLength(500)->placeholder('/old-page'),
                Select::make('status_code')->label('Type')->options(Redirect::STATUSES)->required()->default(301)->native(false)->live(),
                TextInput::make('destination')->label('To (published page)')->maxLength(500)->placeholder('/services/cloud-devops')
                    ->required(fn (Get $get) => (int) $get('status_code') !== 410)->hidden(fn (Get $get) => (int) $get('status_code') === 410),
                TextInput::make('reason')->required()->maxLength(300),
                Toggle::make('is_active')->label('Active')->helperText('Inactive redirects are kept for review and do nothing.'),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->defaultSort('updated_at', 'desc')->columns([
            TextColumn::make('source_path')->label('From')->searchable()->fontFamily('mono'),
            TextColumn::make('destination')->label('To')->placeholder('Gone (410)')->fontFamily('mono'),
            TextColumn::make('status_code')->label('Status'),
            TextColumn::make('origin')->badge()->color(fn (string $state) => $state === 'legacy' ? 'warning' : 'gray'),
            IconColumn::make('is_active')->label('Active')->boolean(),
            TextColumn::make('reason')->wrap()->toggleable(),
            TextColumn::make('creator.name')->label('By')->placeholder('System')->toggleable(),
        ])->filters([TernaryFilter::make('is_active')->label('Active'), SelectFilter::make('origin')->options(['manual' => 'Manual', 'legacy' => 'Legacy site', 'automatic' => 'Automatic'])])
            ->recordActions([EditAction::make()])
            ->emptyStateHeading('No redirects');
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListRedirects::route('/'),
            'create' => Pages\CreateRedirect::route('/create'),
            'edit' => Pages\EditRedirect::route('/{record}/edit'),
        ];
    }
}

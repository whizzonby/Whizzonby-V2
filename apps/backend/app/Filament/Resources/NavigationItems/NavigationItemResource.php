<?php

namespace App\Filament\Resources\NavigationItems;

use App\Modules\Content\Models\NavigationItem;
use App\Modules\Content\Models\NavigationMenu;
use App\Modules\Content\Models\Page;
use App\Modules\Content\Models\Service;
use BackedEnum;
use Closure;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Grouping\Group;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class NavigationItemResource extends Resource
{
    protected static ?string $model = NavigationItem::class;

    protected static ?string $slug = 'navigation';

    protected static ?string $navigationLabel = 'Navigation';

    protected static ?string $modelLabel = 'navigation item';

    protected static string|\UnitEnum|null $navigationGroup = 'Website Management';

    protected static ?int $navigationSort = 20;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBars3;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()->columns(2)->schema([
                Select::make('navigation_menu_id')->label('Menu')
                    ->options(fn () => NavigationMenu::query()->pluck('name', 'id'))
                    ->required()->native(false)->live(),
                Select::make('parent_id')->label('Parent item')
                    ->helperText('Optional. Child items appear in the dropdown or mega menu.')
                    ->options(fn (Get $get, ?NavigationItem $record) => NavigationItem::query()
                        ->where('navigation_menu_id', $get('navigation_menu_id'))
                        ->whereNull('parent_id')
                        ->when($record, fn ($q) => $q->whereKeyNot($record->getKey()))
                        ->pluck('label', 'id'))
                    ->native(false)->nullable(),
                TextInput::make('label')->required()->maxLength(64),
                TextInput::make('sort_order')->numeric()->minValue(0)->maxValue(65535)->default(0),
                Radio::make('link_type')->label('Links to')
                    ->options([
                        NavigationItem::LINK_SERVICE => 'A service',
                        NavigationItem::LINK_PAGE => 'A CMS page',
                        NavigationItem::LINK_URL => 'A specific URL',
                    ])
                    ->default(NavigationItem::LINK_PAGE)->required()->live()->inline(),
                Select::make('page_id')->label('Page')
                    ->options(fn () => Page::query()->orderBy('title')->get()
                        ->mapWithKeys(fn (Page $p) => [$p->id => $p->title.($p->isPublished() ? '' : ' (not published)')]))
                    ->searchable()
                    ->visible(fn (Get $get) => $get('link_type') === NavigationItem::LINK_PAGE)
                    ->required(fn (Get $get) => $get('link_type') === NavigationItem::LINK_PAGE)
                    ->helperText('Links to unpublished pages are hidden on the public site automatically.'),
                Select::make('service_id')->label('Service')
                    ->options(fn () => Service::query()->orderBy('display_order')->get()
                        ->mapWithKeys(fn (Service $s) => [$s->id => $s->title.($s->isPublished() ? '' : ' (not published)')]))
                    ->visible(fn (Get $get) => $get('link_type') === NavigationItem::LINK_SERVICE)
                    ->required(fn (Get $get) => $get('link_type') === NavigationItem::LINK_SERVICE)
                    ->helperText('Links to unpublished services are hidden on the public site automatically.'),
                TextInput::make('url')->label('URL')->maxLength(2048)
                    ->placeholder('/contact or https://…')
                    ->visible(fn (Get $get) => $get('link_type') === NavigationItem::LINK_URL)
                    ->required(fn (Get $get) => $get('link_type') === NavigationItem::LINK_URL)
                    ->rule(fn () => function (string $attribute, mixed $value, Closure $fail) {
                        if (! NavigationItem::isSafeUrl($value)) {
                            $fail('Use a site-relative path starting with "/" or a full https:// address.');
                        }
                    })
                    ->helperText('Only link to routes that are complete. Unfinished pages must not be published in navigation.'),
                Toggle::make('is_visible')->label('Visible on public website')->default(false),
                Toggle::make('open_in_new_tab')->label('Open in a new tab'),
                Select::make('style')->options([NavigationItem::STYLE_LINK => 'Normal link', NavigationItem::STYLE_CTA => 'Call-to-action button (header)'])
                    ->default(NavigationItem::STYLE_LINK)->required()->native(false),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultGroup(Group::make('menu.name')->label('Menu')->titlePrefixedWithLabel(false))
            ->reorderable('sort_order')
            ->defaultSort('sort_order')
            ->columns([
                TextColumn::make('label')->weight('medium')
                    ->description(fn (NavigationItem $record) => $record->parent ? 'Under: '.$record->parent->label : null),
                TextColumn::make('target')->label('Destination')->color('gray')
                    ->state(fn (NavigationItem $record) => match ($record->link_type) {
                        NavigationItem::LINK_PAGE => $record->page ? $record->page->publicPath() : '(page removed)',
                        NavigationItem::LINK_SERVICE => $record->service ? $record->service->publicPath() : '(service removed)',
                        default => $record->url,
                    }),
                IconColumn::make('is_visible')->label('Visible')->boolean(),
                TextColumn::make('public_status')->label('Public status')->badge()
                    ->state(fn (NavigationItem $record) => $record->resolvedHref() !== null ? 'Live' : 'Hidden')
                    ->color(fn (string $state) => $state === 'Live' ? 'success' : 'gray')
                    ->tooltip('Live only when the item is visible and its page or service is published.'),
            ])
            ->filters([
                SelectFilter::make('navigation_menu_id')->label('Menu')->relationship('menu', 'name'),
            ])
            ->recordActions([EditAction::make(), DeleteAction::make()])
            ->emptyStateHeading('No navigation items')
            ->emptyStateDescription('Add items once their destination pages are complete and published.');
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with(['menu', 'parent', 'page', 'service']);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListNavigationItems::route('/'),
            'create' => Pages\CreateNavigationItem::route('/create'),
            'edit' => Pages\EditNavigationItem::route('/{record}/edit'),
        ];
    }
}

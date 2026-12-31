<?php

namespace App\Filament\Resources\Products;

use App\Filament\Resources\Projects\ProjectResource;
use App\Filament\Resources\Projects\RelationManagers\ApprovalHistoryRelationManager;
use App\Modules\Content\Models\MediaAsset;
use App\Modules\Portfolio\ExternalUrl;
use App\Modules\Portfolio\Models\Product;
use App\Modules\Portfolio\ProductAvailability;
use App\Modules\Portfolio\ProductPlatform;
use App\Modules\Portfolio\PublicationStatus;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

/**
 * Portfolio → Products (spec §29): what a product does. Links are shown only when marked
 * verified, and must be https (store links must point at the official stores).
 */
class ProductResource extends Resource
{
    protected static ?string $model = Product::class;

    protected static string|\UnitEnum|null $navigationGroup = 'Website Management';

    protected static ?int $navigationSort = 3;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCube;

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        $link = fn (string $url, string $verified, string $label, ?array $hosts) => [
            TextInput::make($url)->label($label)->maxLength(2048)->rule(ExternalUrl::rule($hosts))
                ->helperText($hosts ? 'Must be an https:// link to '.implode(', ', $hosts).'.' : 'Must be an https:// address.'),
            Toggle::make($verified)->label('Destination verified')->inline(false)
                ->helperText('Only verified links get a button on the website.'),
        ];

        return $schema->columns(1)->components([
            Section::make('Workflow')->columns(4)->visibleOn('edit')->schema(ProjectResource::statusEntries()),
            Section::make()->schema([
                Callout::make('Present only what the product actually does today')
                    ->description("Don't imply research or prototypes are commercially available. No downloads, user numbers, ratings, prices or customer claims without evidence.")
                    ->warning(),
            ]),
            Tabs::make()->tabs([
                Tab::make('Product')->columns(2)->schema([
                    TextInput::make('name')->required()->maxLength(120),
                    TextInput::make('slug')->required()->maxLength(80)->unique(ignoreRecord: true)->regex('/^[a-z0-9]+(?:-[a-z0-9]+)*$/')
                        ->helperText('Page address: /products/{slug}.'),
                    TextInput::make('category')->maxLength(120),
                    Select::make('project_id')->label('Related project')->relationship('project', 'title')->searchable()->preload()->nullable()
                        ->helperText('Its case study, technologies and screenshots appear on the product page once published.'),
                    Select::make('logo_media_id')->label('Logo')->searchable()->nullable()
                        ->options(fn () => MediaAsset::query()->where('mime_type', 'like', 'image/%')->latest()->limit(200)->get()
                            ->mapWithKeys(fn (MediaAsset $m) => [$m->id => ($m->is_fixture ? '[FIXTURE] ' : '').($m->alt_text ?: $m->original_filename)])),
                    TextInput::make('display_order')->numeric()->minValue(0)->maxValue(1000)->default(0),
                    Textarea::make('summary')->maxLength(400)->rows(2)->columnSpanFull(),
                    RichEditor::make('description')->label('What the product does')->columnSpanFull()
                        ->toolbarButtons([['bold', 'italic', 'link'], ['bulletList', 'orderedList'], ['undo', 'redo']]),
                    RichEditor::make('problem')->label('Problem addressed')->columnSpanFull()
                        ->toolbarButtons([['bold', 'italic'], ['bulletList'], ['undo', 'redo']]),
                    Textarea::make('audience')->label('Intended audience')->maxLength(400)->rows(2)->columnSpanFull(),
                ]),
                Tab::make('Features & availability')->columns(2)->schema([
                    Repeater::make('features')->label('Verified features')->schema([
                        TextInput::make('title')->required()->maxLength(120),
                        Textarea::make('text')->maxLength(400)->rows(2),
                    ])->maxItems(16)->reorderable()->collapsible()->itemLabel(fn (array $state) => $state['title'] ?? null)->defaultItems(0)->columnSpanFull(),
                    CheckboxList::make('platforms')->options(ProductPlatform::options())->columns(5)->columnSpanFull(),
                    Select::make('availability')->options(ProductAvailability::options())->required()->native(false)->default(ProductAvailability::InDevelopment->value),
                    Textarea::make('availability_note')->maxLength(400)->rows(2),
                    Repeater::make('highlights')->label('Engineering highlights')->simple(TextInput::make('value')->required()->maxLength(200))
                        ->maxItems(8)->reorderable()->defaultItems(0)->columnSpanFull(),
                ]),
                Tab::make('Links & permission')->columns(2)->schema([
                    ...$link('website_url', 'website_verified', 'Product website', null),
                    ...$link('app_store_url', 'app_store_verified', 'App Store', ExternalUrl::APP_STORE_HOSTS),
                    ...$link('play_store_url', 'play_store_verified', 'Google Play', ExternalUrl::PLAY_STORE_HOSTS),
                    Toggle::make('permission_publish')->label('Permission to present this product confirmed')->columnSpanFull(),
                ]),
                Tab::make('Search engines')->schema([
                    Section::make()->relationship('seo')->schema([
                        TextInput::make('meta_title')->maxLength(70),
                        Textarea::make('meta_description')->rows(2)->maxLength(170),
                    ]),
                ]),
            ])->persistTabInQueryString(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('display_order')
            ->columns([
                TextColumn::make('name')->searchable()->weight('medium')->description(fn (Product $r) => $r->category),
                TextColumn::make('availability')->badge()->color('gray')->formatStateUsing(fn (ProductAvailability $state) => $state->label()),
                TextColumn::make('publication_status')->label('Publication')->badge()
                    ->formatStateUsing(fn (PublicationStatus $state) => $state->label())->color(fn (PublicationStatus $state) => ProjectResource::statusColor($state)),
                TextColumn::make('updated_at')->label('Updated')->since()->sortable(),
            ])
            ->filters([SelectFilter::make('publication_status')->label('Publication')->options(PublicationStatus::options())])
            ->recordActions([EditAction::make(), ProjectResource::restoreAction()])
            ->emptyStateHeading('No products yet');
    }

    public static function getRelations(): array
    {
        return [ApprovalHistoryRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListProducts::route('/'),
            'create' => Pages\CreateProduct::route('/create'),
            'edit' => Pages\EditProduct::route('/{record}/edit'),
        ];
    }
}

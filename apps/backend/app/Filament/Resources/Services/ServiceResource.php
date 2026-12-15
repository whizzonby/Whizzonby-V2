<?php

namespace App\Filament\Resources\Services;

use App\Modules\Content\Models\MediaAsset;
use App\Modules\Content\Models\Service;
use App\Modules\Identity\Permission;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Website Management → Services. Content editors maintain service copy without code changes.
 * The seven approved services can't be deleted (unpublish instead). Navigation links to an
 * unpublished service are hidden automatically, so links never break.
 */
class ServiceResource extends Resource
{
    protected static ?string $model = Service::class;

    protected static string|\UnitEnum|null $navigationGroup = 'Website Management';

    protected static ?int $navigationSort = 5;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSquares2x2;

    protected static ?string $recordTitleAttribute = 'title';

    public static function canPublish(): bool
    {
        return (bool) auth()->user()?->can(Permission::ServicesManage->value);
    }

    /** @return array<int,string> */
    public static function imageOptions(): array
    {
        return MediaAsset::query()->where('visibility', MediaAsset::VISIBILITY_PUBLIC)->where('mime_type', 'like', 'image/%')
            ->latest()->get()->mapWithKeys(fn (MediaAsset $m) => [$m->id => ($m->alt_text ?: $m->original_filename).' ('.$m->width.'×'.$m->height.')'])->all();
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Section::make()->schema([
                Callout::make('Proposed marketing copy, not verified company facts')
                    ->description('Describe what the service involves. Do not add client names, certifications, accreditations, statistics, guaranteed outcomes, response times or prices unless they have been verified and approved.')
                    ->warning(),
            ]),
            Tabs::make()->tabs([
                Tab::make('Overview')->columns(2)->schema([
                    TextInput::make('title')->required()->maxLength(120),
                    TextInput::make('slug')->required()->maxLength(80)->unique(ignoreRecord: true)
                        ->regex('/^[a-z0-9]+(?:-[a-z0-9]+)*$/')
                        ->disabled(fn (?Service $record) => $record && in_array($record->slug, Service::APPROVED_SLUGS, true))
                        ->helperText('Part of the page address: /services/{slug}. Approved service slugs are fixed.'),
                    TextInput::make('eyebrow')->maxLength(80)->helperText('Short label above the page heading.'),
                    TextInput::make('display_order')->numeric()->minValue(0)->maxValue(1000)->default(0),
                    Select::make('status')->options([Service::STATUS_DRAFT => 'Draft', Service::STATUS_PUBLISHED => 'Published'])
                        ->default(Service::STATUS_DRAFT)->required()->native(false)
                        ->disabled(fn () => ! static::canPublish())
                        ->helperText('Unpublishing hides the page and every navigation link to it.'),
                    TextInput::make('headline')->maxLength(200)->columnSpanFull()->helperText('Page heading. Defaults to the title.'),
                    Textarea::make('summary')->required()->maxLength(400)->rows(3)->columnSpanFull()
                        ->helperText('Used in service listings, navigation and the default meta description.'),
                    RichEditor::make('description')->label('Introduction')->columnSpanFull()
                        ->toolbarButtons([['bold', 'italic', 'link'], ['h3'], ['bulletList', 'orderedList'], ['undo', 'redo']]),
                    Select::make('featured_image_id')->label('Featured image')->options(fn () => static::imageOptions())
                        ->searchable()->nullable()->columnSpanFull()
                        ->helperText('Choose a public image from the Media library. Without one, the page uses its default photograph.'),
                ]),
                Tab::make('Challenges & capabilities')->schema([
                    Repeater::make('challenges')->label('Organisational challenges')->simple(TextInput::make('value')->required()->maxLength(240))
                        ->maxItems(8)->reorderable()->defaultItems(0),
                    Repeater::make('capabilities')->schema([
                        TextInput::make('title')->required()->maxLength(120),
                        Textarea::make('text')->maxLength(400)->rows(2),
                    ])->maxItems(14)->reorderable()->collapsible()->itemLabel(fn (array $state) => $state['title'] ?? null)->defaultItems(0),
                ]),
                Tab::make('Deliverables & technology')->schema([
                    Repeater::make('deliverables')->label('Typical deliverables')->simple(TextInput::make('value')->required()->maxLength(200))
                        ->maxItems(12)->reorderable()->defaultItems(0),
                    Repeater::make('technologies')->label('Relevant technologies')->simple(TextInput::make('value')->required()->maxLength(60))
                        ->maxItems(20)->reorderable()->defaultItems(0)
                        ->helperText('Keep this short and relevant: the page is about outcomes, not a list of languages.'),
                    Repeater::make('engagement_models')->schema([
                        TextInput::make('title')->required()->maxLength(120),
                        Textarea::make('text')->maxLength(400)->rows(2),
                    ])->maxItems(6)->reorderable()->collapsible()->itemLabel(fn (array $state) => $state['title'] ?? null)->defaultItems(0),
                ]),
                Tab::make('FAQs & related')->schema([
                    Repeater::make('faqs')->label('Frequently asked questions')->schema([
                        TextInput::make('question')->required()->maxLength(200),
                        Textarea::make('answer')->required()->maxLength(1500)->rows(3),
                    ])->maxItems(10)->reorderable()->collapsible()->itemLabel(fn (array $state) => $state['question'] ?? null)->defaultItems(0),
                    Select::make('relatedServices')->label('Related services')
                        ->relationship('relatedServices', 'title', fn (Builder $query, ?Service $record) => $query->when($record, fn ($q) => $q->whereKeyNot($record->getKey())))
                        ->multiple()->preload()->maxItems(4)
                        ->helperText('Only published related services are shown on the website.'),
                ]),
                Tab::make('Search engines')->schema([
                    Section::make()->relationship('seo')->schema([
                        TextInput::make('meta_title')->maxLength(70)->helperText('Up to 70 characters. Defaults to the title.'),
                        Textarea::make('meta_description')->rows(2)->maxLength(170)->helperText('Up to 170 characters. Defaults to the summary.'),
                    ]),
                ]),
            ])->persistTabInQueryString(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->reorderable('display_order')->defaultSort('display_order')
            ->columns([
                ImageColumn::make('featuredImage.uuid')->label('')->width(64)->height(40)
                    ->state(fn (Service $record) => $record->featuredImage?->publicUrl() ? url($record->featuredImage->publicUrl()) : null),
                TextColumn::make('title')->searchable()->weight('medium')->description(fn (Service $record) => '/services/'.$record->slug),
                TextColumn::make('status')->badge()->formatStateUsing(fn (string $state) => ucfirst($state))
                    ->color(fn (string $state) => $state === Service::STATUS_PUBLISHED ? 'success' : 'gray'),
                TextColumn::make('updated_at')->label('Updated')->since()->sortable(),
            ])
            ->recordActions([
                EditAction::make(),
                Action::make('togglePublish')
                    ->label(fn (Service $record) => $record->status === Service::STATUS_PUBLISHED ? 'Unpublish' : 'Publish')
                    ->icon(fn (Service $record) => $record->status === Service::STATUS_PUBLISHED ? Heroicon::OutlinedEyeSlash : Heroicon::OutlinedEye)
                    ->requiresConfirmation()
                    ->modalDescription(fn (Service $record) => $record->status === Service::STATUS_PUBLISHED
                        ? 'The page will be removed from the website. Navigation links to it are hidden automatically.'
                        : 'The page will be visible on the website.')
                    ->visible(fn () => static::canPublish())
                    ->action(function (Service $record) {
                        $record->status = $record->status === Service::STATUS_PUBLISHED ? Service::STATUS_DRAFT : Service::STATUS_PUBLISHED;
                        $record->save();
                        Notification::make()->title($record->status === Service::STATUS_PUBLISHED ? 'Service published' : 'Service unpublished')->success()->send();
                    }),
                DeleteAction::make(),
            ])
            ->emptyStateHeading('No services yet')
            ->emptyStateDescription('Run the content seeder to load the seven approved service areas.');
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with('featuredImage');
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListServices::route('/'),
            'create' => Pages\CreateService::route('/create'),
            'edit' => Pages\EditService::route('/{record}/edit'),
        ];
    }
}

<?php

namespace App\Filament\Resources\ContentPages;

use App\Filament\Forms\PageSectionsField;
use App\Filament\Resources\Services\ServiceResource;
use App\Modules\Content\Models\Page;
use App\Modules\Identity\Permission;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\RestoreAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Support\Str;

class ContentPageResource extends Resource
{
    protected static ?string $model = Page::class;

    protected static ?string $slug = 'pages';

    protected static ?string $modelLabel = 'page';

    protected static string|\UnitEnum|null $navigationGroup = 'Website Management';

    protected static ?int $navigationSort = 10;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentText;

    protected static ?string $recordTitleAttribute = 'title';

    public static function canPublish(): bool
    {
        return (bool) auth()->user()?->can(Permission::PagesPublish->value);
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(3)->components([
            Section::make('Content')->columnSpan(2)->schema([
                TextInput::make('title')
                    ->required()->maxLength(255)
                    ->live(onBlur: true)
                    ->afterStateUpdated(function (?string $state, Set $set, string $operation) {
                        if ($operation === 'create') {
                            $set('slug', Str::slug((string) $state));
                        }
                    }),
                TextInput::make('slug')
                    ->required()->maxLength(160)
                    ->prefix('/')
                    ->regex('/^[a-z0-9]+(?:-[a-z0-9]+)*$/')
                    ->notIn(Page::RESERVED_SLUGS)
                    ->unique(ignoreRecord: true)
                    ->helperText('The page address. Lowercase letters, numbers and hyphens. Addresses used by built-in pages (about, services, contact…) are reserved.'),
                Select::make('type')->options([Page::TYPE_STANDARD => 'Standard page', Page::TYPE_LEGAL => 'Legal notice'])
                    ->default(Page::TYPE_STANDARD)->required()->native(false)->live(),
                Textarea::make('introduction')->rows(3)->maxLength(1000)->helperText('Shown under the page heading.'),
                Textarea::make('summary')->rows(2)->maxLength(500)->helperText('Used in listings and as the default meta description.'),
                Select::make('featured_image_id')->label('Featured image')
                    ->options(fn () => ServiceResource::imageOptions())->searchable()->nullable(),
                RichEditor::make('body')->label('Body text (optional)')
                    ->helperText('Simple pages can use this text. Structured sections below are rendered after it.')
                    ->toolbarButtons([
                        ['bold', 'italic', 'link'],
                        ['h2', 'h3'],
                        ['bulletList', 'orderedList', 'blockquote'],
                        ['undo', 'redo'],
                    ]),
                PageSectionsField::make(),
            ]),
            Section::make('Publishing')->columnSpan(1)->schema([
                Select::make('status')
                    ->options([Page::STATUS_DRAFT => 'Draft', Page::STATUS_PUBLISHED => 'Published'])
                    ->default(Page::STATUS_DRAFT)
                    ->required()->native(false)
                    ->disabled(fn () => ! static::canPublish())
                    ->helperText(fn (Get $get) => match (true) {
                        ! static::canPublish() => 'You need the publish permission to change this.',
                        $get('type') === Page::TYPE_LEGAL => 'Legal notices can only be published once the legal review below is approved.',
                        default => null,
                    }),
                DateTimePicker::make('published_at')
                    ->label('Publish date')
                    ->seconds(false)
                    ->disabled(fn () => ! static::canPublish())
                    ->helperText('Leave blank to publish immediately.'),
                Select::make('legal_review_status')->label('Legal review')
                    ->options([Page::LEGAL_DRAFT => 'Draft: not reviewed', Page::LEGAL_IN_REVIEW => 'In review', Page::LEGAL_APPROVED => 'Approved for publication'])
                    ->default(Page::LEGAL_DRAFT)->native(false)
                    ->visible(fn (Get $get) => $get('type') === Page::TYPE_LEGAL)
                    ->disabled(fn () => ! static::canPublish()),
                TextInput::make('legal_reviewed_by')->label('Reviewed by')->maxLength(160)
                    ->visible(fn (Get $get) => $get('type') === Page::TYPE_LEGAL)
                    ->required(fn (Get $get) => $get('legal_review_status') === Page::LEGAL_APPROVED)
                    ->helperText('Name and role of the person who approved the notice.'),
                DatePicker::make('legal_reviewed_on')->label('Review date')
                    ->visible(fn (Get $get) => $get('type') === Page::TYPE_LEGAL)
                    ->required(fn (Get $get) => $get('legal_review_status') === Page::LEGAL_APPROVED),
            ]),
            Section::make('Search engine metadata')->columnSpan(2)->collapsible()
                ->relationship('seo')
                ->schema([
                    TextInput::make('meta_title')->maxLength(70)->helperText('Up to 70 characters. Defaults to the page title.'),
                    Textarea::make('meta_description')->rows(2)->maxLength(170),
                    TextInput::make('canonical_url')->url()->maxLength(2048)->rule('starts_with:https://'),
                    Select::make('robots')->native(false)->placeholder('Default (index, follow)')
                        ->options(['noindex, follow' => 'noindex, follow', 'noindex, nofollow' => 'noindex, nofollow']),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('updated_at', 'desc')
            ->columns([
                TextColumn::make('title')->searchable()->sortable()->weight('medium'),
                TextColumn::make('slug')->prefix('/')->searchable()->color('gray'),
                TextColumn::make('type')->badge()
                    ->state(fn (Page $record) => $record->isLegal()
                        ? 'Legal: '.match ($record->legal_review_status) {
                            Page::LEGAL_APPROVED => 'approved',
                            Page::LEGAL_IN_REVIEW => 'in review',
                            default => 'DRAFT, not reviewed',
                        }
                        : 'Standard')
                    ->color(fn (Page $record) => $record->isLegal() && $record->legal_review_status !== Page::LEGAL_APPROVED ? 'warning' : 'gray'),
                TextColumn::make('status')->badge()
                    ->color(fn (string $state) => $state === Page::STATUS_PUBLISHED ? 'success' : 'gray')
                    ->formatStateUsing(fn (string $state) => ucfirst($state)),
                TextColumn::make('published_at')->dateTime('j M Y, H:i')->sortable()->placeholder('—'),
                TextColumn::make('editor.name')->label('Last edited by')->placeholder('—')->toggleable(),
                TextColumn::make('updated_at')->since()->sortable()->label('Updated'),
            ])
            ->filters([
                SelectFilter::make('status')->options([Page::STATUS_DRAFT => 'Draft', Page::STATUS_PUBLISHED => 'Published']),
                TrashedFilter::make(),
            ])
            ->recordActions([
                EditAction::make(),
                Action::make('togglePublish')
                    ->label(fn (Page $record) => $record->status === Page::STATUS_PUBLISHED ? 'Unpublish' : 'Publish')
                    ->icon(fn (Page $record) => $record->status === Page::STATUS_PUBLISHED ? Heroicon::OutlinedEyeSlash : Heroicon::OutlinedEye)
                    ->requiresConfirmation()
                    ->visible(fn (Page $record) => static::canPublish() && ! $record->trashed())
                    ->action(function (Page $record) {
                        $publish = $record->status !== Page::STATUS_PUBLISHED;
                        $record->status = $publish ? Page::STATUS_PUBLISHED : Page::STATUS_DRAFT;
                        if ($publish && $record->published_at === null) {
                            $record->published_at = now();
                        }
                        $record->save();
                    }),
                DeleteAction::make(),
                RestoreAction::make(),
            ])
            ->emptyStateHeading('No pages yet')
            ->emptyStateDescription('Pages are stored here. A page only appears on the public website once it is published and linked from the navigation.');
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListContentPages::route('/'),
            'create' => Pages\CreateContentPage::route('/create'),
            'edit' => Pages\EditContentPage::route('/{record}/edit'),
        ];
    }

    public static function getRecordRouteBindingEloquentQuery(): Builder
    {
        return parent::getRecordRouteBindingEloquentQuery()->withoutGlobalScopes([SoftDeletingScope::class]);
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with('editor')->withoutGlobalScopes([SoftDeletingScope::class]);
    }
}

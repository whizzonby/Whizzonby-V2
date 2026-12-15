<?php

namespace App\Filament\Resources\MediaAssets;

use App\Modules\Content\MediaUploader;
use App\Modules\Content\Models\MediaAsset;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\RestoreAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Support\Number;

/**
 * Website Management → Media library. Website images only (JPEG, PNG, WebP). Files are checked
 * and re-encoded by MediaUploader. Every image records its source and licence, so the
 * database is the asset register for uploaded media.
 */
class MediaAssetResource extends Resource
{
    protected static ?string $model = MediaAsset::class;

    protected static ?string $slug = 'media';

    protected static ?string $modelLabel = 'image';

    protected static ?string $navigationLabel = 'Media library';

    protected static string|\UnitEnum|null $navigationGroup = 'Website Management';

    protected static ?int $navigationSort = 30;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPhoto;

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            Section::make('Image')->columnSpan(1)->schema([
                FileUpload::make('file')->label('Image file')
                    ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp', 'image/svg+xml'])
                    ->maxSize(MediaUploader::MAX_BYTES / 1024)
                    ->storeFiles(false)
                    ->required(fn (string $operation) => $operation === 'create')
                    ->visible(fn (string $operation) => $operation === 'create')
                    ->helperText('JPEG, PNG or WebP up to 8 MB (checked and re-encoded; camera metadata including location is removed), or an SVG architecture diagram up to 2 MB (rebuilt from an allowlist: scripts, links and embedded content are removed).'),
                TextInput::make('original_filename')->disabled()->visible(fn (string $operation) => $operation === 'edit'),
                Radio::make('visibility')->options([
                    MediaAsset::VISIBILITY_PRIVATE => 'Private: not available on the website',
                    MediaAsset::VISIBILITY_PUBLIC => 'Public: can be used on published pages',
                ])->default(MediaAsset::VISIBILITY_PRIVATE)->required()->live(),
                TextInput::make('alt_text')->label('Alternative text')->maxLength(500)
                    ->required(fn (Get $get) => $get('visibility') === MediaAsset::VISIBILITY_PUBLIC)
                    ->helperText('Describe what the image shows. Never imply that stock photography shows Whizzonby staff, offices or clients.'),
                Textarea::make('caption')->maxLength(500)->rows(2),
            ]),
            Section::make('Source and licence')->columnSpan(1)->schema([
                TextInput::make('source_url')->label('Source URL')->url()->maxLength(2048)->rule('starts_with:https://')
                    ->required(fn (Get $get) => $get('visibility') === MediaAsset::VISIBILITY_PUBLIC),
                TextInput::make('creator')->label('Photographer or creator')->maxLength(255),
                TextInput::make('licence')->maxLength(255)->placeholder('e.g. Unsplash License, Company-owned')
                    ->required(fn (Get $get) => $get('visibility') === MediaAsset::VISIBILITY_PUBLIC),
                TextInput::make('licence_url')->label('Licence URL')->url()->maxLength(2048)->rule('starts_with:https://'),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                ImageColumn::make('preview')->label('')->width(72)->height(48)
                    ->state(fn (MediaAsset $record) => route('filament.admin.media-preview', ['uuid' => $record->uuid])),
                TextColumn::make('alt_text')->label('Alternative text')->limit(50)->placeholder('—')->searchable()
                    ->description(fn (MediaAsset $record) => $record->original_filename),
                TextColumn::make('dimensions')->state(fn (MediaAsset $record) => $record->width.' × '.$record->height),
                TextColumn::make('size_bytes')->label('Size')->formatStateUsing(fn (int $state) => Number::fileSize($state)),
                TextColumn::make('mime_type')->label('Type')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('licence')->placeholder('Not recorded')->description(fn (MediaAsset $record) => $record->creator),
                TextColumn::make('visibility')->badge()->formatStateUsing(fn (string $state) => ucfirst($state))
                    ->color(fn (string $state) => $state === MediaAsset::VISIBILITY_PUBLIC ? 'success' : 'gray'),
            ])
            ->filters([
                SelectFilter::make('visibility')->options([MediaAsset::VISIBILITY_PUBLIC => 'Public', MediaAsset::VISIBILITY_PRIVATE => 'Private']),
                TrashedFilter::make(),
            ])
            ->recordActions([EditAction::make(), DeleteAction::make(), RestoreAction::make()])
            ->emptyStateHeading('No images yet')
            ->emptyStateDescription('Upload licensed images to use them on pages and services.');
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->where('disk', MediaUploader::DISK)->withoutGlobalScopes([SoftDeletingScope::class]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListMediaAssets::route('/'),
            'create' => Pages\CreateMediaAsset::route('/create'),
            'edit' => Pages\EditMediaAsset::route('/{record}/edit'),
        ];
    }
}

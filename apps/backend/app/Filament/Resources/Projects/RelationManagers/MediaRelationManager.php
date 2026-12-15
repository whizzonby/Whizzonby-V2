<?php

namespace App\Filament\Resources\Projects\RelationManagers;

use App\Modules\Content\Models\MediaAsset;
use App\Modules\Portfolio\MediaKind;
use App\Modules\Portfolio\Models\Project;
use App\Modules\Portfolio\Models\ProjectMedia;
use App\Modules\Portfolio\PublicationStatus;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * Screenshots, logos, photographs and architecture diagrams for a project (spec §38).
 * Images are uploaded in the Media library first (private by default), then attached here.
 * They appear on the website only when "Permitted for publication" is set AND the project is
 * approved and published.
 */
class MediaRelationManager extends RelationManager
{
    protected static string $relationship = 'media';

    protected static ?string $title = 'Images, screenshots and diagrams';

    public function isReadOnly(): bool
    {
        $owner = $this->getOwnerRecord();

        return ! $owner instanceof Project || $owner->publication_status === PublicationStatus::Archived
            || ! auth()->user()?->can('update', $owner);
    }

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return (bool) auth()->user()?->can('view', $ownerRecord);
    }

    public function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            Callout::make('Before permitting publication, check the image')
                ->description('No personal information, customer names, email addresses, credentials, API keys, internal URLs, financial records or other sensitive data. Redact or exclude anything sensitive. Never use a mock-up to represent an existing product.')
                ->warning()->columnSpanFull(),
            Select::make('media_asset_id')->label('Image from the media library')->required()->searchable()->columnSpanFull()
                ->options(fn () => MediaAsset::query()->where('mime_type', 'like', 'image/%')->latest()->limit(200)->get()
                    ->mapWithKeys(fn (MediaAsset $m) => [$m->id => ($m->is_fixture ? '[FIXTURE] ' : '').($m->alt_text ?: $m->original_filename).' ('.$m->width.'×'.$m->height.')'])),
            Select::make('kind')->options(MediaKind::options())->required()->native(false)->live(),
            TextInput::make('sort_order')->numeric()->minValue(0)->maxValue(1000)->default(0),
            TextInput::make('title')->maxLength(160)->required(fn (Get $get) => $get('kind') === MediaKind::Diagram->value)
                ->helperText('Required for diagrams.'),
            TextInput::make('version')->maxLength(40)->visible(fn (Get $get) => $get('kind') === MediaKind::Diagram->value)
                ->helperText('e.g. "v2, March 2026".'),
            Textarea::make('caption')->maxLength(400)->rows(2)->columnSpanFull(),
            Textarea::make('description')->label('Text description')->maxLength(4000)->rows(4)->columnSpanFull()
                ->visible(fn (Get $get) => $get('kind') === MediaKind::Diagram->value)
                ->helperText('Describe the components and how data flows, for people who can\'t see the diagram. No IP addresses, hostnames, credentials or private identifiers.'),
            Toggle::make('is_cover')->label('Use as the cover image'),
            Toggle::make('publish_permitted')->label('Permitted for publication')
                ->helperText('Development fixtures can never be permitted. Changing this resets an approved project.'),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->reorderable('sort_order')->defaultSort('sort_order')
            ->columns([
                ImageColumn::make('preview')->label('')->width(72)->height(44)
                    ->state(fn (ProjectMedia $record) => $record->asset ? route('filament.admin.media-preview', ['uuid' => $record->asset->uuid]) : null),
                TextColumn::make('kind')->formatStateUsing(fn (MediaKind $state) => $state->label())->badge()->color('gray'),
                TextColumn::make('title')->placeholder('—')->description(fn (ProjectMedia $record) => $record->asset?->alt_text),
                IconColumn::make('asset.is_fixture')->label('Fixture')->boolean()->trueColor('warning'),
                IconColumn::make('is_cover')->label('Cover')->boolean(),
                IconColumn::make('publish_permitted')->label('Permitted')->boolean(),
            ])
            ->headerActions([CreateAction::make()->label('Attach image')])
            ->recordActions([EditAction::make(), DeleteAction::make()->label('Detach')])
            ->emptyStateHeading('No images yet')
            ->emptyStateDescription('Upload real screenshots or diagrams in the Media library, then attach them here.');
    }
}

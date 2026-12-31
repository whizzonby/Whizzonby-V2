<?php

namespace App\Filament\Resources\Technologies;

use App\Modules\Content\Models\MediaAsset;
use App\Modules\Portfolio\ExternalUrl;
use App\Modules\Portfolio\Models\Technology;
use App\Modules\Portfolio\TechnologyCategory;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

/**
 * Portfolio → Technologies (spec §31). Shown only inside published project content; there are
 * no technology landing pages. No certification or partner status is recorded here.
 */
class TechnologyResource extends Resource
{
    protected static ?string $model = Technology::class;

    protected static string|\UnitEnum|null $navigationGroup = 'Website Management';

    protected static ?int $navigationSort = 4;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCpuChip;

    protected static ?string $recordTitleAttribute = 'name';

    protected static ?string $navigationLabel = 'Technologies';

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            TextInput::make('name')->required()->maxLength(80),
            TextInput::make('slug')->required()->maxLength(80)->unique(ignoreRecord: true)->regex('/^[a-z0-9]+(?:-[a-z0-9]+)*$/'),
            Select::make('category')->options(TechnologyCategory::options())->required()->native(false),
            TextInput::make('website_url')->label('Official website')->maxLength(2048)->rule(ExternalUrl::rule()),
            Textarea::make('description')->label('Short description')->maxLength(300)->rows(2)->columnSpanFull(),
            Select::make('logo_media_id')->label('Logo (optional, approved only)')->nullable()->searchable()->columnSpanFull()
                ->options(fn () => MediaAsset::query()->where('visibility', MediaAsset::VISIBILITY_PUBLIC)->where('mime_type', 'like', 'image/%')->latest()->limit(200)
                    ->pluck('original_filename', 'id'))
                ->helperText('Only public media-library images. Use a logo only where its trademark guidelines permit.'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')->searchable()->weight('medium'),
                TextColumn::make('category')->formatStateUsing(fn (TechnologyCategory $state) => $state->label())->badge()->color('gray'),
                TextColumn::make('projects_count')->counts('projects')->label('Projects'),
            ])
            ->filters([SelectFilter::make('category')->options(TechnologyCategory::options())])
            ->recordActions([EditAction::make(), DeleteAction::make()])
            ->emptyStateHeading('No technologies yet');
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManageTechnologies::route('/'),
        ];
    }
}

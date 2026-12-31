<?php

namespace App\Filament\Resources\Crm\Templates;

use App\Filament\Crm\CrmUi;
use App\Modules\BusinessDevelopment\Enums\TemplatePurpose;
use App\Modules\BusinessDevelopment\Models\CommunicationTemplate;
use App\Modules\BusinessDevelopment\TemplateRenderer;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/**
 * Business Development → Email Templates (spec §20). Editable drafts with a fixed list of
 * placeholders. Never used for bulk or cold-email campaigns: every message is reviewed by a person.
 */
class TemplateResource extends Resource
{
    protected static ?string $model = CommunicationTemplate::class;

    protected static ?string $slug = 'business-development/email-templates';

    protected static string|\UnitEnum|null $navigationGroup = CrmUi::BD;

    protected static ?int $navigationSort = 85;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentText;

    protected static ?string $navigationLabel = 'Email Templates';

    protected static bool $isGloballySearchable = false;

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(3)->components([
            Section::make('Template')->columnSpan(2)->schema([
                TextInput::make('name')->required()->maxLength(160),
                TextInput::make('subject')->required()->maxLength(200),
                Textarea::make('body')->required()->rows(14)->maxLength(20000),
            ]),
            Section::make('Use')->columnSpan(1)->schema([
                Select::make('purpose')->options(TemplatePurpose::options())->required()->native(false)
                    ->helperText('Direct-marketing templates are deliberately not supported.'),
                Toggle::make('is_active')->label('Available for drafting'),
                TextEntry::make('placeholders')->label('Placeholders you can use')
                    ->state(collect(TemplateRenderer::PLACEHOLDERS)->map(fn ($label, $key) => '{{ '.$key.' }} — '.$label)->values()->all())
                    ->listWithLineBreaks()->helperText('Company values come only from verified settings. Missing values block sending; nothing is invented.'),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->defaultSort('name')->columns([
            TextColumn::make('name')->weight('medium')->searchable(),
            TextColumn::make('purpose')->formatStateUsing(fn (TemplatePurpose $state) => $state->label()),
            TextColumn::make('subject')->wrap()->toggleable(),
            IconColumn::make('is_active')->label('Active')->boolean(),
            TextColumn::make('updated_at')->label('Updated')->since(),
        ])->recordActions([EditAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListTemplates::route('/'),
            'edit' => Pages\EditTemplate::route('/{record}/edit'),
        ];
    }
}

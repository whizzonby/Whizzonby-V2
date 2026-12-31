<?php

namespace App\Filament\Resources\Procurement\Readiness;

use App\Filament\Procurement\ProcurementUi;
use App\Modules\Procurement\Enums\Applicability;
use App\Modules\Procurement\Enums\ReadinessCategory;
use App\Modules\Procurement\Enums\ReadinessStatus;
use App\Modules\Procurement\Models\ReadinessRequirement;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Grouping\Group;
use Filament\Tables\Table;

/**
 * Procurement → Readiness Checklist (spec §21). Internal preparation items. The page header
 * shows progress against applicable items only, labelled as internal preparation progress.
 */
class ReadinessRequirementResource extends Resource
{
    protected static ?string $model = ReadinessRequirement::class;

    protected static ?string $slug = 'procurement/readiness';

    protected static string|\UnitEnum|null $navigationGroup = ProcurementUi::GROUP;

    protected static ?int $navigationSort = 10;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentCheck;

    protected static ?string $navigationLabel = 'Readiness Checklist';

    protected static ?string $modelLabel = 'readiness requirement';

    protected static ?string $recordTitleAttribute = 'title';

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            Section::make('Requirement')->columns(2)->columnSpanFull()->schema([
                TextInput::make('title')->required()->maxLength(200)->columnSpanFull(),
                Textarea::make('description')->rows(2)->maxLength(2000)->columnSpanFull(),
                Select::make('category')->options(ReadinessCategory::options())->required()->native(false),
                Select::make('applicability')->options(Applicability::options())->required()->native(false)
                    ->helperText('Only Applicable items count towards preparation progress.'),
                TextInput::make('procurement_context')->label('Relevant procurement context')->maxLength(600)->columnSpanFull(),
                TextInput::make('source_url')->label('Official source')->url()->maxLength(2048)->columnSpanFull(),
            ]),
            Section::make('Progress')->columns(3)->columnSpanFull()->schema([
                Select::make('status')->options(ReadinessStatus::options())->required()->native(false)
                    ->helperText('Expiring soon and Expired are also worked out automatically from the expiry date.'),
                ProcurementUi::responsibleSelect(),
                Select::make('procurement_document_id')->label('Supporting document')->relationship('document', 'title')->searchable()->preload()->nullable(),
                TextInput::make('evidence_reference')->label('Supporting evidence (reference)')->maxLength(600)->columnSpanFull()
                    ->helperText('Where the evidence is held, e.g. a register entry or a document title. No passwords.'),
                DatePicker::make('review_date'),
                DatePicker::make('expiry_date'),
                Textarea::make('internal_notes')->rows(3)->maxLength(4000)->columnSpanFull(),
            ]),
        ]);
    }

    public static function statusColor(ReadinessStatus $s): string
    {
        return match ($s) {
            ReadinessStatus::Verified => 'success',
            ReadinessStatus::ExpiringSoon, ReadinessStatus::AwaitingReview, ReadinessStatus::InPreparation => 'warning',
            ReadinessStatus::Expired, ReadinessStatus::Missing => 'danger',
            ReadinessStatus::NotApplicable => 'gray',
        };
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('display_order')
            ->defaultGroup(Group::make('category')->getTitleFromRecordUsing(fn (ReadinessRequirement $r) => $r->category->label()))
            ->columns([
                TextColumn::make('title')->searchable()->wrap()->weight('medium')->description(fn (ReadinessRequirement $r) => $r->procurement_context),
                TextColumn::make('applicability')->badge()->color('gray')->formatStateUsing(fn (Applicability $state) => $state->label()),
                TextColumn::make('effective_status')->label('Status')->badge()
                    ->state(fn (ReadinessRequirement $r) => $r->effectiveStatus())
                    ->formatStateUsing(fn (ReadinessStatus $state) => $state->label())
                    ->color(fn (ReadinessStatus $state) => self::statusColor($state)),
                TextColumn::make('responsible.name')->label('Responsible')->placeholder('Unassigned'),
                TextColumn::make('expiry_date')->label('Expires')->date('j M Y')->placeholder('—'),
            ])
            ->filters([
                SelectFilter::make('category')->options(ReadinessCategory::options()),
                SelectFilter::make('status')->options(ReadinessStatus::options()),
                SelectFilter::make('applicability')->options(Applicability::options()),
            ])
            ->recordActions([EditAction::make()])
            ->emptyStateHeading('No readiness requirements')
            ->emptyStateDescription('Run the procurement seeder to load the starter checklist.');
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListReadinessRequirements::route('/'),
            'create' => Pages\CreateReadinessRequirement::route('/create'),
            'edit' => Pages\EditReadinessRequirement::route('/{record}/edit'),
        ];
    }
}

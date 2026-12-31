<?php

namespace App\Filament\Resources\Commercial\Documents;

use App\Filament\Crm\CrmUi;
use App\Modules\BusinessDevelopment\Models\CommercialOpportunity;
use App\Modules\Commercial\Enums\CommercialDocumentType;
use App\Modules\Commercial\Models\CommercialDocument;
use App\Modules\Commercial\Models\Contract;
use App\Modules\Identity\Permission;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Commercial Management → Commercial Documents (spec §30). Private files (PDF only) with versions,
 * malware scanning when a scanner exists and quarantine otherwise, permission-checked and audited
 * downloads. Never part of the public procurement library.
 */
class CommercialDocumentResource extends Resource
{
    protected static ?string $model = CommercialDocument::class;

    protected static ?string $slug = 'commercial/documents';

    protected static string|\UnitEnum|null $navigationGroup = CrmUi::COMMERCIAL;

    protected static ?int $navigationSort = 40;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedFolder;

    protected static ?string $navigationLabel = 'Commercial Documents';

    protected static bool $isGloballySearchable = false;

    public static function getEloquentQuery(): Builder
    {
        $q = parent::getEloquentQuery()->with(['latestVersion', 'organisation']);

        return CrmUi::can(Permission::CommercialDocumentsConfidential) ? $q : $q->where('is_confidential', false);
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(3)->components([
            Section::make()->columnSpanFull()->schema([
                Callout::make('Private commercial documents')->description('PDF only, up to 20 MB. Uploads are scanned when a scanner is configured; otherwise they stay quarantined until a security review is recorded. These files never appear on the public website.')->info(),
            ]),
            Section::make('Document')->columnSpan(2)->columns(2)->schema([
                TextInput::make('title')->required()->maxLength(200)->columnSpanFull(),
                Select::make('document_type')->options(CommercialDocumentType::options())->required()->native(false),
                Toggle::make('is_confidential')->label('Confidential')->default(true)->helperText('Only people with confidential access can open it.'),
                CrmUi::organisationSelect(),
                Select::make('commercial_opportunity_id')->label('Opportunity')->native(false)->searchable()->nullable()
                    ->options(fn () => CommercialOpportunity::query()->latest()->limit(200)->get()->mapWithKeys(fn ($o) => [$o->id => "{$o->reference} {$o->title}"])),
                Select::make('contract_id')->label('Contract')->native(false)->searchable()->nullable()
                    ->options(fn () => Contract::query()->latest()->limit(200)->get()->mapWithKeys(fn ($c) => [$c->id => "{$c->reference} {$c->title}"])),
            ]),
            Section::make('Retention')->columnSpan(1)->schema([
                CrmUi::userSelect('owner_id', 'Owner', Permission::CommercialDocumentsView)->default(fn () => auth()->id()),
                DatePicker::make('retention_review_on')->label('Retention review')->helperText('Proposed retention periods are pending owner and legal review.'),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->defaultSort('updated_at', 'desc')
            ->columns([
                TextColumn::make('title')->searchable()->weight('medium')->wrap()->description(fn (CommercialDocument $r) => $r->organisation?->name),
                TextColumn::make('document_type')->label('Type')->formatStateUsing(fn (CommercialDocumentType $state) => $state->label()),
                TextColumn::make('latestVersion.version_number')->label('Version')->formatStateUsing(fn ($state) => $state ? "v{$state}" : null)->placeholder('No file yet'),
                TextColumn::make('latestVersion.scan_status')->label('File status')->badge()
                    ->formatStateUsing(fn (?string $state) => match ($state) {
                        'cleared' => 'Cleared', 'quarantined' => 'Quarantined: review needed', 'rejected' => 'Rejected', default => null
                    })
                    ->color(fn (?string $state) => match ($state) {
                        'cleared' => 'success', 'quarantined' => 'warning', 'rejected' => 'danger', default => 'gray'
                    })->placeholder('—'),
                IconColumn::make('is_confidential')->label('Confidential')->boolean()->trueIcon('heroicon-o-lock-closed')->falseIcon(''),
                TextColumn::make('updated_at')->label('Updated')->since(),
            ])
            ->filters([SelectFilter::make('document_type')->label('Type')->options(CommercialDocumentType::options())])
            ->recordActions([EditAction::make()])
            ->emptyStateHeading('No commercial documents')
            ->emptyStateDescription('Approved proposal and quotation PDFs are filed here automatically. Upload signed contracts, NDAs and other documents as PDFs.');
    }

    public static function getRelations(): array
    {
        return [RelationManagers\VersionsRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListCommercialDocuments::route('/'),
            'create' => Pages\CreateCommercialDocument::route('/create'),
            'edit' => Pages\EditCommercialDocument::route('/{record}/edit'),
        ];
    }
}

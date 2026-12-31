<?php

namespace App\Filament\Resources\Procurement\Documents;

use App\Filament\Procurement\ProcurementUi;
use App\Modules\Identity\Permission;
use App\Modules\Procurement\Enums\DocumentCategory;
use App\Modules\Procurement\Enums\DocumentVisibility;
use App\Modules\Procurement\Enums\VersionStatus;
use App\Modules\Procurement\Models\DocumentVersion;
use App\Modules\Procurement\Models\ProcurementDocument;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Procurement → Document Library (spec §11–§14). The document holds identity and visibility;
 * files live in immutable versions managed (upload, security review, approval, publication,
 * withdrawal) in the Versions tab.
 */
class ProcurementDocumentResource extends Resource
{
    protected static ?string $model = ProcurementDocument::class;

    protected static ?string $slug = 'procurement/documents';

    protected static string|\UnitEnum|null $navigationGroup = ProcurementUi::GROUP;

    protected static ?int $navigationSort = 5;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentText;

    protected static ?string $navigationLabel = 'Document Library';

    protected static ?string $modelLabel = 'procurement document';

    protected static ?string $recordTitleAttribute = 'title';

    public static function getNavigationBadge(): ?string
    {
        if (! ProcurementUi::can(Permission::DocumentsApprove)) {
            return null;
        }
        $waiting = DocumentVersion::query()->where('status', VersionStatus::InReview)->count();

        return $waiting > 0 ? (string) $waiting : null;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            Section::make()->columnSpanFull()->schema([
                Callout::make('Only approved, published versions are ever distributed')
                    ->description('Upload files as new versions in the Versions tab. Each version is checked, reviewed and approved before it can be published; approved files can never be replaced. Visibility decides who can obtain the published file.')
                    ->info(),
            ]),
            TextInput::make('title')->required()->maxLength(160),
            TextInput::make('slug')->required()->maxLength(100)->unique(ignoreRecord: true)->regex('/^[a-z0-9]+(?:-[a-z0-9]+)*$/')
                ->helperText('Used in the download address.'),
            Select::make('category')->options(DocumentCategory::options())->required()->native(false),
            Select::make('visibility')->options(DocumentVisibility::options())->required()->native(false)->default(DocumentVisibility::Internal->value)
                ->disabled(fn (?ProcurementDocument $record) => $record !== null && ! ProcurementUi::can(Permission::DocumentsPublish))
                ->helperText('Public: anyone can download the published version. On request: listed publicly, file released only after an approved request. Internal: never listed or served.'),
            Textarea::make('description')->maxLength(600)->rows(2)->columnSpanFull()->helperText('Shown in the public library listing.'),
            ProcurementUi::responsibleSelect('owner_id', Permission::DocumentsView)->label('Document owner'),
            TextInput::make('display_order')->numeric()->minValue(0)->maxValue(1000)->default(0),
            Toggle::make('requires_email_verification')->label('Require email verification for access links')->columnSpanFull()
                ->helperText('For sensitive documents: the recipient must also enter a one-time code sent to the approved address.'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('title')
            ->columns([
                TextColumn::make('title')->searchable()->weight('medium')->description(fn (ProcurementDocument $d) => $d->category->label()),
                TextColumn::make('visibility')->badge()->formatStateUsing(fn (DocumentVisibility $state) => $state->label())
                    ->color(fn (DocumentVisibility $state) => match ($state) {
                        DocumentVisibility::Public => 'success', DocumentVisibility::OnRequest => 'info', DocumentVisibility::Internal => 'gray',
                    }),
                TextColumn::make('publishedVersion.version_label')->label('Published version')->placeholder('None')
                    ->description(fn (ProcurementDocument $d) => $d->withdrawn_at ? 'Withdrawn' : null),
                TextColumn::make('publishedVersion.expiry_date')->label('Expires')->date('j M Y')->placeholder('—'),
                TextColumn::make('owner.name')->label('Owner')->placeholder('—'),
                TextColumn::make('updated_at')->label('Updated')->since()->sortable(),
            ])
            ->filters([
                SelectFilter::make('category')->options(DocumentCategory::options()),
                SelectFilter::make('visibility')->options(DocumentVisibility::options()),
                TernaryFilter::make('awaiting')->label('Awaiting approval')
                    ->queries(
                        true: fn (Builder $q) => $q->whereHas('versions', fn ($v) => $v->where('status', VersionStatus::InReview)),
                        false: fn (Builder $q) => $q->whereDoesntHave('versions', fn ($v) => $v->where('status', VersionStatus::InReview)),
                    ),
            ])
            ->recordActions([EditAction::make()])
            ->emptyStateHeading('No procurement documents yet')
            ->emptyStateDescription('Create a document, then upload its first version. Missing documents are tracked in the Readiness Checklist, not here.');
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with(['publishedVersion', 'owner']);
    }

    public static function getRelations(): array
    {
        return [RelationManagers\VersionsRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListProcurementDocuments::route('/'),
            'create' => Pages\CreateProcurementDocument::route('/create'),
            'edit' => Pages\EditProcurementDocument::route('/{record}/edit'),
        ];
    }
}

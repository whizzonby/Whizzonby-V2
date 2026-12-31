<?php

namespace App\Filament\Resources\Procurement\CapabilityStatements;

use App\Filament\Procurement\ProcurementUi;
use App\Modules\Identity\Permission;
use App\Modules\Procurement\CapabilityStatements;
use App\Modules\Procurement\Enums\DocumentVisibility;
use App\Modules\Procurement\Enums\StatementStatus;
use App\Modules\Procurement\Models\CapabilityStatement;
use App\Modules\Procurement\Models\CapabilityStatementTemplate;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Str;
use Livewire\Component;

/**
 * Procurement → Capability Statements (spec §22–§24). Choose a template and the approved
 * content to include, preview a watermarked draft at any time, then submit, approve (which
 * generates and freezes the PDF) and publish to the document library.
 */
class CapabilityStatementResource extends Resource
{
    protected static ?string $model = CapabilityStatement::class;

    protected static ?string $slug = 'procurement/capability-statements';

    protected static string|\UnitEnum|null $navigationGroup = ProcurementUi::GROUP;

    protected static ?int $navigationSort = 6;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentChartBar;

    protected static ?string $navigationLabel = 'Capability Statements';

    protected static ?string $modelLabel = 'capability statement';

    protected static ?string $recordTitleAttribute = 'title';

    /** Editable only while a working draft exists. */
    private static function editable(?CapabilityStatement $record): bool
    {
        return $record === null || in_array($record->status, [StatementStatus::Draft, StatementStatus::NeedsReview, StatementStatus::Withdrawn], true);
    }

    public static function statusColor(StatementStatus $s): string
    {
        return match ($s) {
            StatementStatus::Published => 'success', StatementStatus::Approved => 'info', StatementStatus::InReview => 'warning',
            StatementStatus::NeedsReview, StatementStatus::Withdrawn => 'danger', StatementStatus::Draft => 'gray',
        };
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Section::make('Status')->columns(4)->visibleOn('edit')->schema([
                TextEntry::make('status')->badge()->formatStateUsing(fn (StatementStatus $state) => $state->label())->color(fn (StatementStatus $state) => self::statusColor($state)),
                TextEntry::make('latest_version')->label('Latest approved version')
                    ->state(fn (?CapabilityStatement $record) => $record?->versions()->value('version_label'))->placeholder('None'),
                TextEntry::make('document.title')->label('Library document')->placeholder('Created on first approval'),
                TextEntry::make('review_reason')->label('Review note')->placeholder('—')->columnSpanFull(),
            ]),
            Section::make()->schema([
                Callout::make('Only approved content is used')
                    ->description('The PDF draws on verified and published company facts, published services, industries and projects, and verified, current credentials. Anything unapproved is left out and listed as a blocker. Optional sections with no approved content are omitted. Use "Preview PDF" at any time; approval freezes the content into an immutable PDF.')
                    ->info(),
            ]),
            Tabs::make()->disabled(fn (?CapabilityStatement $record) => ! self::editable($record))->tabs([
                Tab::make('Statement')->columns(2)->schema([
                    Select::make('capability_statement_template_id')->label('Template')->required()->native(false)
                        ->options(fn () => CapabilityStatementTemplate::query()->where('is_active', true)->orderBy('display_order')->pluck('name', 'id'))
                        ->live()->afterStateUpdated(function (?string $state, Set $set, ?CapabilityStatement $record) {
                            $t = $state ? CapabilityStatementTemplate::query()->find($state) : null;
                            if ($t === null || $record !== null) {
                                return;
                            }
                            $set('title', $t->name);
                            $set('slug', Str::slug($t->name));
                            $set('intended_audience', $t->audience);
                            $set('positioning', $t->focus);
                        }),
                    TextInput::make('title')->required()->maxLength(160),
                    TextInput::make('slug')->required()->maxLength(100)->unique(ignoreRecord: true)->regex('/^[a-z0-9]+(?:-[a-z0-9]+)*$/'),
                    TextInput::make('intended_audience')->maxLength(300),
                    Textarea::make('positioning')->label('Positioning paragraph')->rows(3)->maxLength(1200)->columnSpanFull()
                        ->helperText('Follows the verified company description. State capabilities, not unverified achievements.'),
                    Textarea::make('methodology')->label('Delivery methodology')->rows(4)->maxLength(2000)->columnSpanFull()
                        ->helperText('Optional. Describe how you actually work. Separate paragraphs with a blank line.'),
                    Textarea::make('security_quality')->label('Security and quality approach')->rows(4)->maxLength(2000)->columnSpanFull()
                        ->helperText('Optional. Describe controls that are in place. Never imply certification.'),
                ]),
                Tab::make('Content')->schema([
                    Select::make('services')->relationship('services', 'title', fn ($query) => $query->published())->multiple()->preload()->maxItems(7),
                    Select::make('industries')->relationship('industries', 'title', fn ($query) => $query->published())->multiple()->preload()->maxItems(7)
                        ->helperText('Sectors the services are designed for. Listing a sector is not a claim of contracts in it.'),
                    Select::make('projects')->label('Approved engineering experience')->relationship('projects', 'title')->multiple()->preload()->maxItems(4)
                        ->helperText('Only published projects can be included. Unpublished selections block approval.'),
                    Select::make('credentials')->label('Verified certifications')->relationship('credentials', 'name')->multiple()->preload()
                        ->helperText('Only verified, current, company-held credentials can be included.'),
                ]),
                Tab::make('Contact & distribution')->columns(2)->schema([
                    Select::make('contact_setting')->label('Contact address')->native(false)->required()->default('procurement_email')
                        ->options(['procurement_email' => 'Procurement email (Company Settings)', 'general_email' => 'General enquiries email (Company Settings)']),
                    Select::make('library_visibility')->label('Library visibility when published')->native(false)->required()
                        ->default(DocumentVisibility::Public->value)->options(DocumentVisibility::options()),
                ]),
            ])->persistTabInQueryString(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('updated_at', 'desc')
            ->columns([
                TextColumn::make('title')->searchable()->weight('medium')->description(fn (CapabilityStatement $s) => $s->template->name),
                TextColumn::make('status')->badge()->formatStateUsing(fn (StatementStatus $state) => $state->label())->color(fn (StatementStatus $state) => self::statusColor($state)),
                TextColumn::make('versions_max_version_label')->label('Version')->max('versions', 'version_label')->placeholder('—'),
                TextColumn::make('updated_at')->label('Updated')->since()->sortable(),
            ])
            ->recordActions([EditAction::make()])
            ->emptyStateHeading('No capability statements yet')
            ->emptyStateDescription('Create one from a template. Statements can be previewed as drafts before company facts are verified, but can\'t be approved until they are.');
    }

    /** @return list<Action> */
    public static function workflowActions(): array
    {
        $svc = fn () => app(CapabilityStatements::class);

        return [
            Action::make('preview')->label('Preview PDF')->icon(Heroicon::OutlinedEye)->color('gray')
                ->visible(fn () => ProcurementUi::can(Permission::CapabilitiesGenerate) || ProcurementUi::can(Permission::CapabilitiesApprove))
                ->url(fn (CapabilityStatement $record) => route('filament.admin.procurement-files.statement-preview', ['statement' => $record->id]))
                ->openUrlInNewTab(),
            Action::make('submit')->label('Submit for approval')->icon(Heroicon::OutlinedPaperAirplane)
                ->visible(fn (CapabilityStatement $record) => in_array($record->status, [StatementStatus::Draft, StatementStatus::NeedsReview, StatementStatus::Withdrawn], true)
                    && ProcurementUi::can(Permission::CapabilitiesGenerate))
                ->requiresConfirmation()
                ->action(fn (CapabilityStatement $record, Component $livewire) => ProcurementUi::run(fn () => $svc()->submit($record, ProcurementUi::user()), 'Submitted for approval', $livewire)),
            Action::make('approve')->label('Approve and generate')->icon(Heroicon::OutlinedCheckBadge)->color('success')
                ->visible(fn (CapabilityStatement $record) => $record->status === StatementStatus::InReview && ProcurementUi::can(Permission::CapabilitiesApprove))
                ->requiresConfirmation()
                ->modalDescription(function (CapabilityStatement $record) use ($svc) {
                    $g = $svc()->gather($record);

                    return $g['blockers'] === []
                        ? 'The PDF will be generated from the data shown in the preview and stored as an immutable, approved version. Your name and the date are recorded.'
                        : "This statement can't be approved yet:\n• ".implode("\n• ", $g['blockers']);
                })
                ->action(fn (CapabilityStatement $record, Component $livewire) => ProcurementUi::run(fn () => $svc()->approve($record, ProcurementUi::user()), 'Approved: the PDF was generated', $livewire)),
            Action::make('return')->label('Return for revision')->icon(Heroicon::OutlinedArrowUturnLeft)->color('warning')
                ->visible(fn (CapabilityStatement $record) => $record->status === StatementStatus::InReview && ProcurementUi::can(Permission::CapabilitiesApprove))
                ->schema([Textarea::make('note')->label('What needs to change?')->required()->maxLength(1000)])
                ->action(fn (CapabilityStatement $record, array $data, Component $livewire) => ProcurementUi::run(fn () => $svc()->returnForRevision($record, ProcurementUi::user(), (string) $data['note']), 'Returned for revision', $livewire)),
            Action::make('publish')->label('Publish to library')->icon(Heroicon::OutlinedGlobeAlt)->color('success')
                ->visible(fn (CapabilityStatement $record) => $record->status === StatementStatus::Approved && ProcurementUi::can(Permission::CapabilitiesPublish))
                ->requiresConfirmation()
                ->modalDescription(fn (CapabilityStatement $record) => 'The approved PDF is published in the document library as "'.$record->library_visibility->label().'". It replaces any earlier published version.')
                ->action(fn (CapabilityStatement $record, Component $livewire) => ProcurementUi::run(fn () => $svc()->publish($record, ProcurementUi::user()), 'Published', $livewire)),
            Action::make('revise')->label('Start a revision')->icon(Heroicon::OutlinedPencilSquare)->color('gray')
                ->visible(fn (CapabilityStatement $record) => in_array($record->status, [StatementStatus::Approved, StatementStatus::Published], true) && ProcurementUi::can(Permission::CapabilitiesGenerate))
                ->requiresConfirmation()
                ->modalDescription('The statement becomes editable again. The last approved PDF stays in use until a new version is approved and published.')
                ->action(fn (CapabilityStatement $record, Component $livewire) => ProcurementUi::run(fn () => $svc()->revise($record, ProcurementUi::user()), 'Revision started', $livewire)),
            Action::make('withdraw')->label('Withdraw')->icon(Heroicon::OutlinedNoSymbol)->color('danger')
                ->visible(fn (CapabilityStatement $record) => in_array($record->status, [StatementStatus::Published, StatementStatus::Approved, StatementStatus::NeedsReview], true) && ProcurementUi::can(Permission::CapabilitiesPublish))
                ->requiresConfirmation()
                ->schema([Textarea::make('reason')->required()->maxLength(600)])
                ->action(fn (CapabilityStatement $record, array $data, Component $livewire) => ProcurementUi::run(fn () => $svc()->withdraw($record, ProcurementUi::user(), (string) $data['reason']), 'Withdrawn: the PDF is no longer distributed', $livewire)),
        ];
    }

    public static function getRelations(): array
    {
        return [RelationManagers\StatementVersionsRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListCapabilityStatements::route('/'),
            'create' => Pages\CreateCapabilityStatement::route('/create'),
            'edit' => Pages\EditCapabilityStatement::route('/{record}/edit'),
        ];
    }
}

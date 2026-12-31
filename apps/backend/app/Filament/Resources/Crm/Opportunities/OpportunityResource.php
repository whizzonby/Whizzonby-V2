<?php

namespace App\Filament\Resources\Crm\Opportunities;

use App\Filament\Crm\CrmUi;
use App\Filament\Resources\Crm\Shared\ActivitiesRelationManager;
use App\Modules\BusinessDevelopment\Enums\OpportunityType;
use App\Modules\BusinessDevelopment\Enums\PipelineStage;
use App\Modules\BusinessDevelopment\Enums\Priority;
use App\Modules\BusinessDevelopment\Models\CommercialOpportunity;
use App\Modules\BusinessDevelopment\Models\Partnership;
use App\Modules\BusinessDevelopment\PipelineWorkflow;
use App\Modules\BusinessDevelopment\ProcurementLink;
use App\Modules\Commercial\Money;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Permission;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Business Development → Sales Pipeline (spec §13–§16). The table view of commercial
 * opportunities; the Kanban board is SalesPipelineBoard. Stage changes, closure and
 * qualification are workflow actions (recorded in the history), never plain edits.
 */
class OpportunityResource extends Resource
{
    protected static ?string $model = CommercialOpportunity::class;

    protected static ?string $slug = 'business-development/opportunities';

    protected static string|\UnitEnum|null $navigationGroup = CrmUi::BD;

    protected static ?int $navigationSort = 50;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPresentationChartLine;

    protected static ?string $navigationLabel = 'Sales Pipeline';

    protected static ?string $modelLabel = 'opportunity';

    protected static ?string $recordTitleAttribute = 'title';

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(3)->components([
            Section::make('Opportunity')->columnSpan(2)->columns(2)->schema([
                TextInput::make('title')->required()->maxLength(200)->columnSpanFull(),
                CrmUi::organisationSelect(),
                CrmUi::contactSelect(),
                Select::make('opportunity_type')->options(OpportunityType::options())->required()->native(false),
                Select::make('partnership_id')->label('Through a partnership')->native(false)->nullable()
                    ->options(fn () => Partnership::query()->with('organisation')->get()->mapWithKeys(fn (Partnership $p) => [$p->id => $p->organisation->name.' ('.$p->partnership_type->label().')'])),
                Select::make('services')->relationship('services', 'title', fn ($query) => $query->published()->orderBy('display_order'))->multiple()->preload()->columnSpanFull(),
                Textarea::make('description')->rows(3)->maxLength(5000)->columnSpanFull(),
                Textarea::make('business_requirements')->rows(3)->maxLength(5000)->columnSpanFull(),
            ]),
            Section::make('Forecast')->columnSpan(1)->description('Values stay empty until known. Probability is your assumption, not a prediction.')
                ->visible(fn () => CrmUi::canSeeMoney())->schema([
                    TextInput::make('estimated_value')->numeric()->minValue(0)->maxValue(9999999999999),
                    Select::make('currency')->options(CrmUi::currencies())->native(false)->requiredWith('estimated_value'),
                    TextInput::make('probability')->label('Probability (%)')->integer()->minValue(0)->maxValue(100)->nullable(),
                    DatePicker::make('expected_decision_on')->label('Expected decision'),
                    DatePicker::make('expected_close_on')->label('Expected close'),
                ]),
            Section::make('Ownership')->columnSpanFull()->columns(4)->schema([
                CrmUi::userSelect('assigned_to', 'Assigned to', Permission::CrmOpportunitiesView)
                    ->disabled(fn (?CommercialOpportunity $record) => $record !== null && ! CrmUi::can(Permission::CrmOpportunitiesAssign)),
                Select::make('priority')->options(Priority::options())->required()->native(false)->default(Priority::Medium->value),
                TextInput::make('next_action')->maxLength(255),
                DatePicker::make('next_action_on')->label('Next action by'),
                Textarea::make('notes')->label('Internal notes')->rows(2)->maxLength(10000)->columnSpanFull(),
            ]),
        ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->columns(3)->components([
            Section::make('Opportunity')->columnSpan(2)->columns(2)->schema([
                TextEntry::make('reference')->copyable()->weight('bold'),
                TextEntry::make('stage')->badge()->formatStateUsing(fn (PipelineStage $state) => $state->label())->color(fn (PipelineStage $state) => $state->color()),
                TextEntry::make('organisation.name')->label('Organisation')->placeholder('—'),
                TextEntry::make('contact.full_name')->label('Contact')->placeholder('—'),
                TextEntry::make('opportunity_type')->label('Type')->formatStateUsing(fn (OpportunityType $state) => $state->label()),
                TextEntry::make('services.title')->label('Services')->badge()->placeholder('None selected'),
                TextEntry::make('origin')->label('Came from')->state(fn (CommercialOpportunity $r) => array_values(array_filter([
                    $r->lead ? "Lead {$r->lead->reference}" : null,
                    $r->enquiry ? "Enquiry {$r->enquiry->reference}" : null,
                    $r->procurementOpportunity ? "Tender {$r->procurementOpportunity->reference}" : null,
                ])) ?: null)->listWithLineBreaks()->placeholder('Created directly'),
                TextEntry::make('tender_status')->label('Tender status (procurement)')->visible(fn (CommercialOpportunity $r) => $r->procurementOpportunity !== null)
                    ->state(function (CommercialOpportunity $r) {
                        $t = $r->procurementOpportunity;
                        $suggested = $t ? app(ProcurementLink::class)->suggestedStage($t) : null;

                        return $t ? $t->status->label().($suggested && $suggested !== $r->stage ? " · suggests pipeline stage \"{$suggested->label()}\" (not applied automatically)" : '') : null;
                    }),
                TextEntry::make('description')->columnSpanFull()->extraAttributes(['class' => 'whitespace-pre-line'])->placeholder('—'),
                TextEntry::make('business_requirements')->columnSpanFull()->extraAttributes(['class' => 'whitespace-pre-line'])->placeholder('—'),
                TextEntry::make('close_reason')->label('Close reason')->visible(fn (CommercialOpportunity $r) => filled($r->close_reason))->columnSpanFull(),
                TextEntry::make('won_evidence')->label('Award evidence')->visible(fn (CommercialOpportunity $r) => filled($r->won_evidence))->columnSpanFull(),
            ]),
            Section::make('Forecast and next steps')->columnSpan(1)->schema([
                TextEntry::make('estimated_value')->label('Estimated value')->visible(fn () => CrmUi::canSeeMoney())
                    ->formatStateUsing(fn ($state, CommercialOpportunity $r) => Money::format($state === null ? null : (string) $state, $r->currency))->placeholder('Not recorded'),
                TextEntry::make('probability')->label('Probability (assumption)')->suffix('%')->visible(fn () => CrmUi::canSeeMoney())->placeholder('Not assigned'),
                TextEntry::make('expected_close_on')->label('Expected close')->date('j M Y')->placeholder('—'),
                TextEntry::make('qualification_decision')->label('Qualification')->formatStateUsing(fn (?string $state) => match ($state) {
                    'qualified' => 'Qualified', 'not_qualified' => 'Not qualified', default => 'No decision yet'
                })
                    ->placeholder('No decision yet')->helperText(fn (CommercialOpportunity $r) => $r->qualification_note),
                TextEntry::make('assignee.name')->label('Assigned to')->placeholder('Unassigned'),
                TextEntry::make('next_action')->placeholder('—')->helperText(fn (CommercialOpportunity $r) => $r->next_action_on?->format('j M Y')),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['organisation', 'assignee']))
            ->defaultSort('updated_at', 'desc')
            ->columns([
                TextColumn::make('reference')->searchable()->weight('medium'),
                TextColumn::make('title')->searchable()->wrap()->description(fn (CommercialOpportunity $r) => $r->organisation?->name),
                TextColumn::make('stage')->badge()->formatStateUsing(fn (PipelineStage $state) => $state->label())->color(fn (PipelineStage $state) => $state->color())->sortable(),
                CrmUi::moneyColumn('estimated_value', 'Estimate')->sortable(),
                TextColumn::make('probability')->suffix('%')->placeholder('—')->alignEnd()->visible(fn () => CrmUi::canSeeMoney())->toggleable(),
                TextColumn::make('expected_close_on')->label('Expected close')->date('j M Y')->sortable()->placeholder('—'),
                TextColumn::make('assignee.name')->label('Assigned to')->placeholder('—'),
                TextColumn::make('updated_at')->label('Updated')->since()->sortable()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('stage')->options(PipelineStage::options())->multiple()
                    ->default(array_map(fn (PipelineStage $s) => $s->value, PipelineStage::open())),
                SelectFilter::make('assigned_to')->label('Staff')->relationship('assignee', 'name'),
                SelectFilter::make('services')->label('Service')->relationship('services', 'title'),
                SelectFilter::make('organisation_id')->label('Organisation')->relationship('organisation', 'name')->searchable(),
                SelectFilter::make('opportunity_type')->label('Type')->options(OpportunityType::options()),
                Filter::make('expected_close')->label('Expected close')->schema([DatePicker::make('from'), DatePicker::make('until')])
                    ->query(fn (Builder $query, array $data) => $query
                        ->when($data['from'] ?? null, fn ($w, $d) => $w->whereDate('expected_close_on', '>=', $d))
                        ->when($data['until'] ?? null, fn ($w, $d) => $w->whereDate('expected_close_on', '<=', $d))),
                Filter::make('value')->label('Value')->visible(fn () => CrmUi::canSeeMoney())->schema([
                    Select::make('currency')->options(CrmUi::currencies())->native(false),
                    TextInput::make('min')->numeric()->label('At least'),
                    TextInput::make('max')->numeric()->label('At most'),
                ])->query(fn (Builder $query, array $data) => $query
                    ->when($data['currency'] ?? null, fn ($w, $c) => $w->where('currency', $c))
                    ->when(filled($data['min'] ?? null), fn ($w) => $w->where('estimated_value', '>=', $data['min']))
                    ->when(filled($data['max'] ?? null), fn ($w) => $w->where('estimated_value', '<=', $data['max']))),
            ])
            ->recordActions([ViewAction::make(), EditAction::make()])
            ->emptyStateHeading('No opportunities')
            ->emptyStateDescription('Opportunities come from qualified leads, converted enquiries, linked tenders, or are created directly.');
    }

    /** @return list<Action> */
    public static function workflowActions(): array
    {
        return [
            Action::make('moveStage')->label('Move stage')->icon(Heroicon::OutlinedArrowRight)
                ->authorize(fn () => CrmUi::can(Permission::CrmOpportunitiesManage))
                ->visible(fn (CommercialOpportunity $r) => ! $r->isClosed())
                ->schema(fn (CommercialOpportunity $r) => [
                    Select::make('stage')->label('Move to')->required()->native(false)->options(collect(app(PipelineWorkflow::class)->allowedStages($r))
                        ->reject(fn (PipelineStage $s) => $s->isClosed())->mapWithKeys(fn (PipelineStage $s) => [$s->value => $s->label()])),
                    Textarea::make('reason')->label('Note')->maxLength(1000),
                ])
                ->action(fn (CommercialOpportunity $record, array $data, $livewire) => CrmUi::run(fn () => app(PipelineWorkflow::class)
                    ->move($record, CrmUi::user(), PipelineStage::from($data['stage']), $data['reason'] ?? null), 'Stage updated', $livewire)),
            Action::make('close')->label('Close')->icon(Heroicon::OutlinedFlag)->color('gray')
                ->authorize(fn () => CrmUi::can(Permission::CrmOpportunitiesClose))
                ->visible(fn (CommercialOpportunity $r) => ! $r->isClosed())
                ->schema([
                    Radio::make('outcome')->required()->live()->options([
                        PipelineStage::ClosedWon->value => 'Won (needs evidence)', PipelineStage::ClosedLost->value => 'Lost', PipelineStage::Withdrawn->value => 'Withdrawn',
                    ]),
                    Textarea::make('reason')->label('Reason')->maxLength(1000)->required(fn (Get $get) => in_array($get('outcome'), ['closed_lost', 'withdrawn'], true)),
                    Textarea::make('evidence')->label('Commercial evidence of the award')->maxLength(2000)
                        ->visible(fn (Get $get) => $get('outcome') === 'closed_won')
                        ->helperText('Who awarded it, when, and the reference (e.g. signed order or award letter). Not needed if an executed contract is already recorded.'),
                ])
                ->action(fn (CommercialOpportunity $record, array $data, $livewire) => CrmUi::run(fn () => app(PipelineWorkflow::class)
                    ->move($record, CrmUi::user(), PipelineStage::from($data['outcome']), $data['reason'] ?? null, $data['evidence'] ?? null), 'Opportunity closed', $livewire)),
            Action::make('reopen')->label('Reopen')->icon(Heroicon::OutlinedArrowUturnLeft)->color('gray')
                ->authorize(fn () => CrmUi::can(Permission::CrmOpportunitiesClose))
                ->visible(fn (CommercialOpportunity $r) => $r->isClosed())
                ->schema([Textarea::make('reason')->required()->maxLength(1000)])
                ->action(fn (CommercialOpportunity $record, array $data, $livewire) => CrmUi::run(fn () => app(PipelineWorkflow::class)->reopen($record, CrmUi::user(), $data['reason']), 'Reopened', $livewire)),
            Action::make('qualify')->label('Qualification decision')->icon(Heroicon::OutlinedCheckBadge)->color('gray')
                ->authorize(fn () => CrmUi::can(Permission::CrmOpportunitiesQualify))
                ->visible(fn (CommercialOpportunity $r) => ! $r->isClosed())
                ->modalDescription('The checklist informs your decision; it never decides. Unknown or unmet criteria are written into the record.')
                ->schema([
                    Radio::make('decision')->required()->options(['qualified' => 'Qualified: pursue it', 'not_qualified' => 'Not qualified']),
                    Textarea::make('note')->label('Basis for the decision')->required()->maxLength(800),
                ])
                ->action(fn (CommercialOpportunity $record, array $data, $livewire) => CrmUi::run(fn () => app(PipelineWorkflow::class)
                    ->decideQualification($record, CrmUi::user(), $data['decision'] === 'qualified', $data['note']), 'Decision recorded', $livewire)),
            Action::make('assign')->label('Assign')->icon(Heroicon::OutlinedUserPlus)->color('gray')
                ->authorize(fn () => CrmUi::can(Permission::CrmOpportunitiesAssign))
                ->schema([CrmUi::userSelect('assigned_to', 'Assign to', Permission::CrmOpportunitiesView)])
                ->fillForm(fn (CommercialOpportunity $r) => ['assigned_to' => $r->assigned_to])
                ->action(fn (CommercialOpportunity $record, array $data, $livewire) => CrmUi::run(fn () => app(PipelineWorkflow::class)
                    ->assign($record, CrmUi::user(), $data['assigned_to'] ? User::query()->find($data['assigned_to']) : null), 'Assignment updated', $livewire)),
        ];
    }

    public static function getRelations(): array
    {
        return [
            RelationManagers\QualificationRelationManager::class,
            ActivitiesRelationManager::class,
            RelationManagers\StageHistoryRelationManager::class,
        ];
    }

    public static function getGloballySearchableAttributes(): array
    {
        return ['reference', 'title'];
    }

    public static function getGlobalSearchResultDetails(Model $record): array
    {
        return $record instanceof CommercialOpportunity ? ['Stage' => $record->stage->label()] : [];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListOpportunities::route('/'),
            'create' => Pages\CreateOpportunity::route('/create'),
            'view' => Pages\ViewOpportunity::route('/{record}'),
            'edit' => Pages\EditOpportunity::route('/{record}/edit'),
        ];
    }
}

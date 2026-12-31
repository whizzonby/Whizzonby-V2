<?php

namespace App\Filament\Resources\Procurement\Opportunities;

use App\Filament\Crm\CrmUi;
use App\Filament\Procurement\ProcurementUi;
use App\Http\Requests\StoreProcurementEnquiryRequest;
use App\Modules\Identity\Permission;
use App\Modules\Procurement\Enums\OpportunityStatus;
use App\Modules\Procurement\Enums\Priority;
use App\Modules\Procurement\Models\Opportunity;
use App\Modules\Procurement\OpportunityWorkflow;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Component;

/**
 * Procurement → Opportunities (spec §28–§31). An internal register of manually identified
 * opportunities. Never public. Deadlines are entered in the buyer's timezone and stored as UTC.
 * Submissions and outcomes are recorded only by an authorised decision maker, with evidence.
 */
class OpportunityResource extends Resource
{
    protected static ?string $model = Opportunity::class;

    protected static ?string $slug = 'procurement/opportunities';

    protected static string|\UnitEnum|null $navigationGroup = ProcurementUi::GROUP;

    protected static ?int $navigationSort = 2;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBriefcase;

    protected static ?string $navigationLabel = 'Opportunities';

    protected static ?string $modelLabel = 'opportunity';

    protected static ?string $recordTitleAttribute = 'title';

    public static function statusColor(OpportunityStatus $s): string
    {
        return match ($s) {
            OpportunityStatus::Awarded => 'success',
            OpportunityStatus::PreparingResponse, OpportunityStatus::Submitted, OpportunityStatus::Clarification => 'info',
            OpportunityStatus::GoNoGo, OpportunityStatus::Qualification, OpportunityStatus::UnderReview => 'warning',
            OpportunityStatus::Unsuccessful, OpportunityStatus::Withdrawn => 'danger',
            default => 'gray',
        };
    }

    public static function form(Schema $schema): Schema
    {
        $tz = fn (Get $get) => in_array($get('deadline_timezone'), timezone_identifiers_list(), true) ? $get('deadline_timezone') : 'Europe/London';

        return $schema->columns(1)->components([
            Section::make('Status')->columns(4)->visibleOn('edit')->schema([
                TextEntry::make('reference')->copyable(),
                TextEntry::make('status')->badge()->formatStateUsing(fn (OpportunityStatus $state) => $state->label())->color(fn (OpportunityStatus $state) => self::statusColor($state)),
                TextEntry::make('decision')->label('Go / no-go')->formatStateUsing(fn (?string $state) => match ($state) {
                    'go' => 'Go', 'no_go' => 'No-go', default => null
                })
                    ->placeholder('Not decided')->helperText(fn (?Opportunity $record) => $record?->decision_at ? ($record->decider->name ?? '—').', '.$record->decision_at->format('j M Y') : null),
                TextEntry::make('unresolved')->label('Unresolved mandatory checks')
                    ->state(fn (?Opportunity $record) => $record ? count($record->unresolvedMandatoryChecks()) : 0)
                    ->color(fn ($state) => $state > 0 ? 'danger' : 'success'),
            ]),
            Section::make()->schema([
                Callout::make('Record only what the buyer has published')
                    ->description('Don\'t estimate contract values or infer eligibility. The qualification checklist informs a human decision; it never declares the company eligible. This register is internal and never published.')
                    ->info(),
            ]),
            Tabs::make()->tabs([
                Tab::make('Opportunity')->columns(2)->schema([
                    TextInput::make('title')->required()->maxLength(200)->columnSpanFull(),
                    TextInput::make('procuring_organisation')->required()->maxLength(200),
                    CrmUi::organisationSelect()->label('CRM organisation')->helperText('Optional link to the buyer in the CRM.')
                        ->visible(fn () => CrmUi::can(Permission::CrmOrganisationsView)),
                    CrmUi::contactSelect()->label('CRM contact')->visible(fn () => CrmUi::can(Permission::CrmContactsView)),
                    Select::make('country')->options(config('countries'))->searchable()->native(false),
                    TextInput::make('jurisdiction')->maxLength(120),
                    TextInput::make('portal')->label('Procurement portal')->maxLength(160),
                    TextInput::make('official_url')->label('Official opportunity URL')->url()->rule('starts_with:https://')->maxLength(2048),
                    TextInput::make('tender_reference')->maxLength(120),
                    TextInput::make('procedure_type')->label('Procedure or type')->maxLength(120),
                    Select::make('priority')->options(Priority::options())->native(false)->required()->default(Priority::Medium->value),
                    Textarea::make('description')->rows(4)->maxLength(10000)->columnSpanFull(),
                    TextInput::make('estimated_value')->label('Estimated value (as published by the buyer)')->numeric()->minValue(0)->maxValue(9999999999999),
                    Select::make('currency')->options(array_combine(StoreProcurementEnquiryRequest::CURRENCIES, StoreProcurementEnquiryRequest::CURRENCIES))
                        ->native(false)->requiredWith('estimated_value'),
                    Select::make('services')->relationship('services', 'title')->multiple()->preload(),
                    Select::make('industries')->relationship('industries', 'title')->multiple()->preload(),
                    ProcurementUi::responsibleSelect('responsible_user_id', Permission::OpportunitiesView),
                ]),
                Tab::make('Dates')->columns(2)->schema([
                    Select::make('deadline_timezone')->label('Buyer\'s timezone')->required()->default('Europe/London')->searchable()
                        ->options(fn () => array_combine(timezone_identifiers_list(), timezone_identifiers_list()))->live()
                        ->helperText('Deadlines below are entered and shown in this timezone.'),
                    DatePicker::make('publication_date'),
                    DateTimePicker::make('clarification_deadline')->seconds(false)->timezone($tz)
                        ->helperText(fn (Get $get) => 'Time in '.$tz($get).'.'),
                    DateTimePicker::make('submission_deadline')->seconds(false)->timezone($tz)
                        ->helperText(fn (Get $get) => 'Time in '.$tz($get).'. Reminders are sent before this deadline.'),
                    DatePicker::make('expected_award_date'),
                ]),
                Tab::make('Notes (internal)')->schema([
                    Textarea::make('supplier_requirements')->label('Relevant supplier requirements')->rows(4)->maxLength(10000),
                    Textarea::make('internal_notes')->rows(4)->maxLength(10000),
                    Select::make('enquiry_id')->label('Related procurement enquiry')->relationship('enquiry', 'reference',
                        fn (Builder $q) => $q->where('category', 'procurement'))->searchable()->nullable()
                        ->visible(fn () => ProcurementUi::can(Permission::EnquiriesView)),
                ]),
            ])->persistTabInQueryString(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('submission_deadline')
            ->columns([
                TextColumn::make('title')->searchable(['title', 'procuring_organisation', 'tender_reference', 'reference'])->weight('medium')->wrap()
                    ->description(fn (Opportunity $o) => $o->procuring_organisation),
                TextColumn::make('status')->badge()->formatStateUsing(fn (OpportunityStatus $state) => $state->label())->color(fn (OpportunityStatus $state) => self::statusColor($state)),
                TextColumn::make('priority')->badge()->formatStateUsing(fn (Priority $state) => $state->label())
                    ->color(fn (Priority $state) => match ($state) {
                        Priority::High => 'danger', Priority::Medium => 'warning', Priority::Low => 'gray'
                    }),
                TextColumn::make('submission_deadline')->label('Submission deadline')->sortable()->placeholder('—')
                    ->formatStateUsing(fn ($state, Opportunity $o) => $o->localDeadline($o->submission_deadline))
                    ->description(fn (Opportunity $o) => $o->submission_deadline && ! $o->isClosed() ? $o->submission_deadline->diffForHumans() : null),
                TextColumn::make('responsible.name')->label('Responsible')->placeholder('—'),
            ])
            ->filters([
                SelectFilter::make('status')->options(OpportunityStatus::options())->multiple(),
                SelectFilter::make('priority')->options(Priority::options()),
                TernaryFilter::make('open')->label('Open opportunities')->default(true)
                    ->queries(
                        true: fn (Builder $q) => $q->whereNotIn('status', array_map(fn ($s) => $s->value, Opportunity::CLOSED)),
                        false: fn (Builder $q) => $q->whereIn('status', array_map(fn ($s) => $s->value, Opportunity::CLOSED)),
                    ),
            ])
            ->recordActions([EditAction::make()])
            ->emptyStateHeading('No opportunities recorded')
            ->emptyStateDescription('Add opportunities you have found on official procurement portals. Nothing here is ever published.');
    }

    /** @return list<Action> */
    public static function workflowActions(): array
    {
        $wf = fn () => app(OpportunityWorkflow::class);

        return [
            Action::make('move')->label('Change status')->icon(Heroicon::OutlinedArrowPath)
                ->visible(fn (Opportunity $record) => $wf()->availableTransitions($record) !== [] && ProcurementUi::can(Permission::OpportunitiesManage))
                ->schema(fn (Opportunity $record) => [
                    Select::make('to')->label('Move to')->required()->native(false)->live()
                        ->options(collect($wf()->availableTransitions($record))->mapWithKeys(fn (OpportunityStatus $s) => [$s->value => $s->label()])->all()),
                    Textarea::make('note')->maxLength(2000)->rows(2)
                        ->required(fn (Get $get) => in_array($get('to'), ['submitted', 'awarded', 'unsuccessful', 'withdrawn'], true)),
                    Textarea::make('evidence')->label('Supporting evidence')->maxLength(1000)->rows(2)
                        ->visible(fn (Get $get) => in_array($get('to'), ['submitted', 'awarded', 'unsuccessful'], true))
                        ->required(fn (Get $get) => in_array($get('to'), ['submitted', 'awarded', 'unsuccessful'], true))
                        ->helperText('For example the portal\'s submission receipt or the buyer\'s award letter. Recording this needs the decision permission. The platform never submits tenders.'),
                ])
                ->action(fn (Opportunity $record, array $data, Component $livewire) => ProcurementUi::run(
                    fn () => $wf()->move($record, ProcurementUi::user(), OpportunityStatus::from($data['to']), $data['note'] ?? null, $data['evidence'] ?? null),
                    'Status updated', $livewire)),
            Action::make('decide')->label('Record go / no-go decision')->icon(Heroicon::OutlinedScale)->color('primary')
                ->visible(fn (Opportunity $record) => $record->status === OpportunityStatus::GoNoGo && ProcurementUi::can(Permission::OpportunitiesDecide))
                ->modalDescription(fn (Opportunity $record) => ($u = $record->unresolvedMandatoryChecks()) === []
                    ? 'All mandatory checks are resolved. This decision is recorded with your name and the date.'
                    : "Mandatory checks not met or unknown:\n• ".implode("\n• ", $u))
                ->schema(fn (Opportunity $record) => [
                    Radio::make('decision')->options(['go' => 'Go: prepare a response', 'no_go' => 'No-go: do not bid'])->required()->live(),
                    Textarea::make('rationale')->label('Reasons for the decision')->required()->maxLength(2000)->rows(3),
                    Toggle::make('acknowledge')->label('I acknowledge the unresolved mandatory checks and still decide to proceed')
                        ->visible(fn (Get $get) => $get('decision') === 'go' && $record->unresolvedMandatoryChecks() !== []),
                ])
                ->action(fn (Opportunity $record, array $data, Component $livewire) => ProcurementUi::run(
                    fn () => $wf()->decide($record, ProcurementUi::user(), $data['decision'] === 'go', (string) $data['rationale'], (bool) ($data['acknowledge'] ?? false)),
                    'Decision recorded', $livewire)),
        ];
    }

    public static function getRelations(): array
    {
        return [
            RelationManagers\QualificationChecksRelationManager::class,
            RelationManagers\RequirementsRelationManager::class,
            RelationManagers\DeadlinesRelationManager::class,
            RelationManagers\StatusHistoryRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListOpportunities::route('/'),
            'create' => Pages\CreateOpportunity::route('/create'),
            'edit' => Pages\EditOpportunity::route('/{record}/edit'),
        ];
    }
}

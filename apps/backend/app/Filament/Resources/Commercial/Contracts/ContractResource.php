<?php

namespace App\Filament\Resources\Commercial\Contracts;

use App\Filament\Crm\CrmUi;
use App\Modules\BusinessDevelopment\Models\CommercialOpportunity;
use App\Modules\Commercial\ContractWorkflow;
use App\Modules\Commercial\Enums\CommercialDocumentType;
use App\Modules\Commercial\Enums\ContractStatus;
use App\Modules\Commercial\Enums\ContractType;
use App\Modules\Commercial\Models\CommercialDocument;
use App\Modules\Commercial\Models\Contract;
use App\Modules\Commercial\Models\Proposal;
use App\Modules\Commercial\Models\Quotation;
use App\Modules\Identity\Permission;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Commercial Management → Contracts (spec §28–§29). A register of agreements made outside the
 * platform: no drafting, no signatures, no automatic renewal or termination. Executed status needs
 * an authorised confirmation with evidence. Dates and milestones drive reminders.
 */
class ContractResource extends Resource
{
    protected static ?string $model = Contract::class;

    protected static ?string $slug = 'commercial/contracts';

    protected static string|\UnitEnum|null $navigationGroup = CrmUi::COMMERCIAL;

    protected static ?int $navigationSort = 30;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentCheck;

    protected static ?string $recordTitleAttribute = 'title';

    public static function form(Schema $schema): Schema
    {
        $executed = fn (?Contract $r) => $r !== null && ! in_array($r->status, [ContractStatus::Draft, ContractStatus::AwaitingSignature], true);

        return $schema->columns(3)->components([
            Callout::make('Agreed terms are locked')->description('The value, currency, type, organisation and start date of an executed contract are kept as recorded. Register a variation as a new contract.')
                ->info()->visible($executed)->columnSpanFull(),
            Section::make('Contract')->columnSpan(2)->columns(2)->schema([
                TextInput::make('title')->required()->maxLength(200)->columnSpanFull(),
                CrmUi::organisationSelect()->required()->disabled($executed),
                CrmUi::contactSelect(),
                Select::make('contract_type')->options(ContractType::options())->required()->native(false)->disabled($executed),
                Select::make('commercial_opportunity_id')->label('Opportunity')->native(false)->searchable()->nullable()
                    ->options(fn () => CommercialOpportunity::query()->latest()->limit(200)->get()->mapWithKeys(fn ($o) => [$o->id => "{$o->reference} {$o->title}"])),
                Select::make('proposal_id')->label('Proposal')->native(false)->searchable()->nullable()
                    ->options(fn () => Proposal::query()->latest()->limit(200)->get()->mapWithKeys(fn ($p) => [$p->id => "{$p->reference} {$p->title}"])),
                Select::make('quotation_id')->label('Quotation')->native(false)->searchable()->nullable()
                    ->options(fn () => Quotation::query()->latest()->limit(200)->get()->mapWithKeys(fn ($query) => [$query->id => "{$query->reference} {$query->title}"])),
                Textarea::make('notes')->label('Internal notes')->rows(3)->maxLength(10000)->columnSpanFull(),
            ]),
            Section::make('Value and dates')->columnSpan(1)->schema([
                TextInput::make('agreed_value')->numeric()->minValue(0)->maxValue(9999999999999)->visible(fn () => CrmUi::canSeeMoney())->disabled($executed),
                Select::make('currency')->options(CrmUi::currencies())->native(false)->requiredWith('agreed_value')->visible(fn () => CrmUi::canSeeMoney())->disabled($executed),
                DatePicker::make('start_on')->label('Start')->disabled($executed),
                DatePicker::make('end_on')->label('End'),
                DatePicker::make('renewal_on')->label('Renewal decision by'),
                TextInput::make('notice_period_days')->label('Notice period (days)')->integer()->minValue(0)->maxValue(3650),
                DatePicker::make('review_on')->label('Commercial review'),
                CrmUi::userSelect('responsible_id', 'Responsible', Permission::ContractsView)->default(fn () => auth()->id()),
            ]),
            Section::make('Milestones')->columnSpanFull()->schema([
                Repeater::make('milestones')->relationship('milestones')->hiddenLabel()->columns(3)->defaultItems(0)->addActionLabel('Add milestone')
                    ->schema([
                        TextInput::make('title')->required()->maxLength(200)->columnSpan(2),
                        DatePicker::make('due_on')->required(),
                    ]),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['organisation', 'responsible']))
            ->defaultSort('updated_at', 'desc')
            ->columns([
                TextColumn::make('reference')->searchable()->weight('medium'),
                TextColumn::make('title')->searchable()->wrap()->description(fn (Contract $r) => $r->organisation?->name),
                TextColumn::make('status')->badge()->formatStateUsing(fn (ContractStatus $state) => $state->label())->color(fn (ContractStatus $state) => $state->color()),
                CrmUi::moneyColumn('agreed_value', 'Agreed value'),
                TextColumn::make('end_on')->label('Ends')->date('j M Y')->sortable()->placeholder('—'),
                TextColumn::make('renewal_on')->label('Renewal by')->date('j M Y')->placeholder('—')->toggleable(),
                TextColumn::make('responsible.name')->label('Responsible')->placeholder('—'),
            ])
            ->filters([SelectFilter::make('status')->options(ContractStatus::options())->multiple(), SelectFilter::make('contract_type')->label('Type')->options(ContractType::options())])
            ->recordActions([EditAction::make()])
            ->emptyStateHeading('No contracts registered')
            ->emptyStateDescription('Register agreements once they exist. Executed status needs evidence and an authorised confirmation.');
    }

    /** @return list<Action|ActionGroup> */
    public static function workflowActions(): array
    {
        $wf = fn () => app(ContractWorkflow::class);

        return [
            Action::make('awaitingSignature')->label('Sent for signature')->icon(Heroicon::OutlinedPaperAirplane)->color('gray')
                ->authorize(fn () => CrmUi::can(Permission::ContractsManage))->visible(fn (Contract $r) => $r->status === ContractStatus::Draft)->requiresConfirmation()
                ->modalDescription('Records that the contract was sent for signature outside the platform.')
                ->action(fn (Contract $record, $livewire) => CrmUi::run(fn () => $wf()->sendForSignature($record, CrmUi::user()), 'Recorded', $livewire)),
            Action::make('execute')->label('Confirm execution')->icon(Heroicon::OutlinedCheckBadge)->color('success')
                ->authorize(fn () => CrmUi::can(Permission::ContractsExecute))
                ->visible(fn (Contract $r) => in_array($r->status, [ContractStatus::Draft, ContractStatus::AwaitingSignature], true))
                ->modalDescription('Confirms the contract was signed by all parties. The platform does not sign anything.')
                ->schema(fn (Contract $r) => [
                    Textarea::make('evidence')->label('Evidence of execution')->required()->minLength(10)->maxLength(2000)
                        ->helperText('Who signed, when, and where the signed copy is held.'),
                    Select::make('signed_document_id')->label('Signed document (optional)')->native(false)->nullable()
                        ->options(fn () => CommercialDocument::query()->where('document_type', CommercialDocumentType::SignedContract)
                            ->where(fn ($query) => $query->where('contract_id', $r->id)->orWhereNull('contract_id'))->pluck('title', 'id'))
                        ->helperText('Must be uploaded and cleared first.'),
                ])
                ->action(fn (Contract $record, array $data, $livewire) => CrmUi::run(fn () => $wf()->confirmExecution($record, CrmUi::user(), $data['evidence'],
                    $data['signed_document_id'] ? CommercialDocument::query()->find($data['signed_document_id']) : null), 'Execution confirmed', $livewire)),
            ActionGroup::make([
                Action::make('activate')->label('Delivery started (active)')->authorize(fn () => CrmUi::can(Permission::ContractsExecute))
                    ->visible(fn (Contract $r) => $r->status === ContractStatus::Executed)->requiresConfirmation()
                    ->action(fn (Contract $record, $livewire) => CrmUi::run(fn () => $wf()->activate($record, CrmUi::user()), 'Marked active', $livewire)),
                Action::make('complete')->label('Completed')->authorize(fn () => CrmUi::can(Permission::ContractsExecute))
                    ->visible(fn (Contract $r) => in_array($r->status, [ContractStatus::Executed, ContractStatus::Active], true))
                    ->schema([Textarea::make('note')->maxLength(1000)])
                    ->action(fn (Contract $record, array $data, $livewire) => CrmUi::run(fn () => $wf()->complete($record, CrmUi::user(), (string) ($data['note'] ?? '')), 'Marked completed', $livewire)),
                Action::make('terminate')->label('Terminated')->color('danger')->authorize(fn () => CrmUi::can(Permission::ContractsExecute))
                    ->visible(fn (Contract $r) => in_array($r->status, [ContractStatus::Executed, ContractStatus::Active], true))
                    ->schema([Textarea::make('reason')->required()->maxLength(1000)])
                    ->action(fn (Contract $record, array $data, $livewire) => CrmUi::run(fn () => $wf()->terminate($record, CrmUi::user(), $data['reason']), 'Termination recorded', $livewire)),
                Action::make('archive')->label('Archive')->authorize(fn () => CrmUi::can(Permission::ContractsManage))
                    ->visible(fn (Contract $r) => in_array($r->status, [ContractStatus::Draft, ContractStatus::Completed, ContractStatus::Expired, ContractStatus::Terminated], true))
                    ->requiresConfirmation()->action(fn (Contract $record, $livewire) => CrmUi::run(fn () => $wf()->archive($record, CrmUi::user()), 'Archived', $livewire)),
                Action::make('history')->label('Status history')->icon(Heroicon::OutlinedClock)->modalSubmitAction(false)->modalCancelActionLabel('Close')
                    ->schema(fn (Contract $r) => [TextEntry::make('h')->hiddenLabel()->state($r->events()->with('user')->get()
                        ->map(fn ($e) => $e->created_at->format('j M Y, H:i').' · '.ContractStatus::from($e->to_status)->label().' · '.($e->user->name ?? 'System').($e->note ? ' · '.$e->note : ''))->all() ?: ['No history yet'])
                        ->listWithLineBreaks()]),
            ])->label('More')->button()->color('gray'),
        ];
    }

    public static function getGloballySearchableAttributes(): array
    {
        return ['reference', 'title'];
    }

    public static function getGlobalSearchResultDetails(Model $record): array
    {
        return $record instanceof Contract ? ['Status' => $record->status->label()] : [];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListContracts::route('/'),
            'create' => Pages\CreateContract::route('/create'),
            'edit' => Pages\EditContract::route('/{record}/edit'),
        ];
    }
}

<?php

namespace App\Filament\Resources\Crm\Leads;

use App\Filament\Crm\CrmUi;
use App\Filament\Resources\Crm\Opportunities\OpportunityResource;
use App\Filament\Resources\Crm\Shared\ActivitiesRelationManager;
use App\Modules\BusinessDevelopment\CrmNotifications;
use App\Modules\BusinessDevelopment\Enums\LeadSource;
use App\Modules\BusinessDevelopment\Enums\LeadStatus;
use App\Modules\BusinessDevelopment\Enums\OpportunityType;
use App\Modules\BusinessDevelopment\Enums\Priority;
use App\Modules\BusinessDevelopment\LeadWorkflow;
use App\Modules\BusinessDevelopment\Models\Lead;
use App\Modules\Commercial\Money;
use App\Modules\Identity\Permission;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Business Development → Leads (spec §11). Leads are created by people (or by converting an
 * enquiry), never automatically. Status changes and conversion go through LeadWorkflow.
 */
class LeadResource extends Resource
{
    protected static ?string $model = Lead::class;

    protected static ?string $slug = 'business-development/leads';

    protected static string|\UnitEnum|null $navigationGroup = CrmUi::BD;

    protected static ?int $navigationSort = 40;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSparkles;

    protected static ?string $recordTitleAttribute = 'title';

    public static function getNavigationBadge(): ?string
    {
        if (! CrmUi::can(Permission::CrmLeadsView)) {
            return null;
        }
        $n = Lead::query()->where('status', LeadStatus::New)->count();

        return $n > 0 ? (string) $n : null;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(3)->components([
            Section::make('Lead')->columnSpan(2)->columns(2)->schema([
                TextInput::make('title')->required()->maxLength(200)->columnSpanFull(),
                CrmUi::organisationSelect(),
                CrmUi::contactSelect(),
                Select::make('source')->options(LeadSource::options())->required()->native(false),
                TextInput::make('source_reference')->maxLength(120)->placeholder('e.g. enquiry or tender reference'),
                Select::make('services')->relationship('services', 'title', fn ($query) => $query->published()->orderBy('display_order'))->multiple()->preload()->columnSpanFull(),
                Textarea::make('description')->rows(4)->maxLength(5000)->columnSpanFull(),
            ]),
            Section::make('Qualification')->columnSpan(1)->schema([
                TextInput::make('estimated_value')->numeric()->minValue(0)->maxValue(9999999999999)->helperText('Optional. Leave empty until known.')
                    ->visible(fn () => CrmUi::canSeeMoney()),
                Select::make('currency')->options(CrmUi::currencies())->native(false)->requiredWith('estimated_value')->visible(fn () => CrmUi::canSeeMoney()),
                Select::make('priority')->options(Priority::options())->required()->native(false)->default(Priority::Medium->value),
                CrmUi::userSelect('assigned_to', 'Assigned to', Permission::CrmLeadsView)
                    ->disabled(fn (?Lead $record) => $record !== null && ! CrmUi::can(Permission::CrmLeadsAssign)),
                TextInput::make('next_action')->maxLength(255),
                DatePicker::make('next_follow_up_on')->label('Next follow-up'),
            ]),
            Section::make('Internal notes')->columnSpanFull()->collapsed()->schema([Textarea::make('notes')->hiddenLabel()->rows(3)->maxLength(10000)]),
        ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->columns(3)->components([
            Section::make('Lead')->columnSpan(2)->columns(2)->schema([
                TextEntry::make('reference')->copyable()->weight('bold'),
                TextEntry::make('status')->badge()->formatStateUsing(fn (LeadStatus $state) => $state->label())->color(fn (LeadStatus $state) => $state->color()),
                TextEntry::make('organisation.name')->label('Organisation')->placeholder('—'),
                TextEntry::make('contact.full_name')->label('Contact')->placeholder('—'),
                TextEntry::make('source')->formatStateUsing(fn (LeadSource $state) => $state->label())->helperText(fn (Lead $r) => $r->source_reference),
                TextEntry::make('services.title')->label('Services')->badge()->placeholder('None selected'),
                TextEntry::make('description')->columnSpanFull()->extraAttributes(['class' => 'whitespace-pre-line'])->placeholder('—'),
                TextEntry::make('disqualification_reason')->columnSpanFull()->visible(fn (Lead $r) => filled($r->disqualification_reason)),
                TextEntry::make('convertedOpportunity.reference')->label('Converted to')->visible(fn (Lead $r) => $r->converted_opportunity_id !== null)
                    ->url(fn (Lead $r) => $r->converted_opportunity_id ? OpportunityResource::getUrl('view', ['record' => $r->converted_opportunity_id]) : null),
            ]),
            Section::make('Next steps')->columnSpan(1)->schema([
                TextEntry::make('estimated_value')->label('Estimated value')->visible(fn () => CrmUi::canSeeMoney())
                    ->formatStateUsing(fn ($state, Lead $r) => Money::format($state === null ? null : (string) $state, $r->currency))->placeholder('Not recorded'),
                TextEntry::make('priority')->formatStateUsing(fn (Priority $state) => $state->label()),
                TextEntry::make('assignee.name')->label('Assigned to')->placeholder('Unassigned'),
                TextEntry::make('next_action')->placeholder('—'),
                TextEntry::make('next_follow_up_on')->label('Next follow-up')->date('j M Y')->placeholder('—'),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['organisation', 'assignee']))
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('reference')->searchable()->weight('medium')->copyable(),
                TextColumn::make('title')->searchable()->wrap()->description(fn (Lead $r) => $r->organisation?->name),
                TextColumn::make('status')->badge()->formatStateUsing(fn (LeadStatus $state) => $state->label())->color(fn (LeadStatus $state) => $state->color()),
                TextColumn::make('source')->formatStateUsing(fn (LeadSource $state) => $state->label())->toggleable(),
                CrmUi::moneyColumn('estimated_value', 'Estimate')->toggleable(),
                TextColumn::make('priority')->formatStateUsing(fn (Priority $state) => $state->label())->toggleable(),
                TextColumn::make('next_follow_up_on')->label('Follow-up')->date('j M Y')->sortable()->placeholder('—')
                    ->color(fn (Lead $r) => $r->next_follow_up_on?->isPast() && $r->isOpen() ? 'danger' : null),
                TextColumn::make('assignee.name')->label('Assigned to')->placeholder('—'),
            ])
            ->filters([
                SelectFilter::make('status')->options(LeadStatus::options())->multiple()
                    ->default([LeadStatus::New->value, LeadStatus::Contacted->value, LeadStatus::Qualifying->value, LeadStatus::Qualified->value]),
                SelectFilter::make('source')->options(LeadSource::options()),
                SelectFilter::make('assigned_to')->label('Assigned to')->relationship('assignee', 'name'),
                SelectFilter::make('services')->relationship('services', 'title')->label('Service'),
            ])
            ->recordActions([ViewAction::make(), EditAction::make()->visible(fn (Lead $r) => $r->isOpen())])
            ->emptyStateHeading('No leads')
            ->emptyStateDescription('Create a lead for a promising contact, or convert an enquiry. Leads are never created automatically.');
    }

    /** @return list<Action> */
    public static function workflowActions(): array
    {
        return [
            Action::make('move')->label('Change status')->icon(Heroicon::OutlinedArrowPath)
                ->authorize(fn () => CrmUi::can(Permission::CrmLeadsManage))
                ->visible(fn (Lead $r) => app(LeadWorkflow::class)->allowedMoves($r) !== [])
                ->schema(fn (Lead $r) => [
                    Select::make('status')->label('New status')->required()->native(false)
                        ->options(collect(app(LeadWorkflow::class)->allowedMoves($r))->mapWithKeys(fn (LeadStatus $s) => [$s->value => $s->label()])),
                    Textarea::make('note')->label('Note (required to disqualify)')->maxLength(1000),
                ])
                ->action(fn (Lead $record, array $data, $livewire) => CrmUi::run(fn () => app(LeadWorkflow::class)->move($record, CrmUi::user(), LeadStatus::from($data['status']), $data['note'] ?? null), 'Status updated', $livewire)),
            Action::make('convert')->label('Convert to opportunity')->icon(Heroicon::OutlinedArrowTrendingUp)->color('success')
                ->authorize(fn () => CrmUi::can(Permission::CrmLeadsConvert) && CrmUi::can(Permission::CrmOpportunitiesManage))
                ->visible(fn (Lead $r) => $r->status === LeadStatus::Qualified)
                ->schema(fn (Lead $r) => [
                    TextInput::make('title')->default($r->title)->required()->maxLength(200),
                    Select::make('opportunity_type')->options(OpportunityType::options())->required()->native(false)->default(OpportunityType::DirectEngagement->value),
                ])
                ->action(function (Lead $record, array $data, $livewire) {
                    CrmUi::run(fn () => app(LeadWorkflow::class)->convert($record, CrmUi::user(), $data), 'Converted to an opportunity', $livewire);
                    if ($record->refresh()->converted_opportunity_id) {
                        $livewire->redirect(OpportunityResource::getUrl('view', ['record' => $record->converted_opportunity_id]));
                    }
                }),
        ];
    }

    public static function getRelations(): array
    {
        return [RelationManagers\StatusHistoryRelationManager::class, ActivitiesRelationManager::class];
    }

    public static function getGloballySearchableAttributes(): array
    {
        return ['reference', 'title'];
    }

    public static function getGlobalSearchResultDetails(Model $record): array
    {
        return $record instanceof Lead ? ['Status' => $record->status->label()] : [];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListLeads::route('/'),
            'create' => Pages\CreateLead::route('/create'),
            'view' => Pages\ViewLead::route('/{record}'),
            'edit' => Pages\EditLead::route('/{record}/edit'),
        ];
    }

    /** Used by CreateLead: records the initial status and notifies the assignee. */
    public static function afterCreated(Lead $lead): void
    {
        app(LeadWorkflow::class)->recordCreated($lead, CrmUi::user(), 'Lead created');
        app(CrmNotifications::class)->leadAssigned($lead, CrmUi::user());
    }
}

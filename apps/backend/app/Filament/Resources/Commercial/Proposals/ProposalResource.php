<?php

namespace App\Filament\Resources\Commercial\Proposals;

use App\Filament\Crm\CrmUi;
use App\Modules\BusinessDevelopment\Models\CommercialOpportunity;
use App\Modules\Commercial\Enums\ProposalStatus;
use App\Modules\Commercial\Enums\ProposalType;
use App\Modules\Commercial\Models\Proposal;
use App\Modules\Commercial\Models\Quotation;
use App\Modules\Commercial\ProposalWorkflow;
use App\Modules\Identity\Approvals\ApprovalDomain;
use App\Modules\Identity\Approvals\ApprovalPolicies;
use App\Modules\Identity\Permission;
use App\Modules\Portfolio\Models\Project;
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
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Commercial Management → Proposals (spec §22–§25). A structured editor (no single free-text
 * blob); the working copy is editable only in Draft or Returned. Approval creates an immutable
 * version with its PDF; changes afterwards need "Start a revision". Nothing is sent to clients
 * from here: submission and outcomes are recorded with evidence.
 */
class ProposalResource extends Resource
{
    protected static ?string $model = Proposal::class;

    protected static ?string $slug = 'commercial/proposals';

    protected static string|\UnitEnum|null $navigationGroup = CrmUi::COMMERCIAL;

    protected static ?int $navigationSort = 10;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentText;

    protected static ?string $recordTitleAttribute = 'title';

    public static function getNavigationBadge(): ?string
    {
        if (! CrmUi::can(Permission::ProposalsApprove)) {
            return null;
        }
        $n = Proposal::query()->where('status', ProposalStatus::InReview)->count();

        return $n > 0 ? (string) $n : null;
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'Proposals awaiting review';
    }

    public static function form(Schema $schema): Schema
    {
        $locked = fn (?Proposal $record) => $record !== null && ! $record->isEditable();

        return $schema->columns(1)->components([
            Callout::make('This proposal is locked')
                ->description('Approved and submitted versions are kept exactly as they were. Use "Start a revision" to prepare a new version, which needs fresh approval.')
                ->warning()->visible($locked),
            Callout::make('Four-eyes approval is off for proposals')
                ->description('The preparer may approve their own proposal; the history records it as self-approved. An administrator can turn four-eyes on under Administration → Approval Policies.')
                ->info()->visible(fn () => ! app(ApprovalPolicies::class)->fourEyes(ApprovalDomain::Proposals)),
            Tabs::make('Proposal')->persistTabInQueryString()->disabled($locked)->tabs([
                Tab::make('Overview')->columns(2)->schema([
                    TextInput::make('title')->required()->maxLength(200)->columnSpanFull(),
                    CrmUi::organisationSelect()->required(),
                    CrmUi::contactSelect(),
                    Select::make('commercial_opportunity_id')->label('Opportunity')->native(false)->searchable()->nullable()
                        ->options(fn () => CommercialOpportunity::query()->open()->latest()->limit(200)->get()->mapWithKeys(fn ($o) => [$o->id => "{$o->reference} {$o->title}"])),
                    Select::make('proposal_type')->options(ProposalType::options())->required()->native(false),
                    Select::make('currency')->options(CrmUi::currencies())->native(false),
                    DatePicker::make('validity_on')->label('Valid until')->required()->minDate(today()),
                    CrmUi::userSelect('responsible_id', 'Responsible', Permission::ProposalsView)->default(fn () => auth()->id()),
                    TextInput::make('change_summary')->label('What changed in this version')->maxLength(500)->columnSpanFull(),
                ]),
                Tab::make('Understanding and solution')->schema([
                    Textarea::make('executive_summary')->rows(5)->maxLength(5000)->helperText('Required before review.'),
                    Textarea::make('client_requirements')->label('Our understanding of your requirements')->rows(5)->maxLength(10000)
                        ->helperText('Only what the client actually told you. Never invent requirements.'),
                    Textarea::make('proposed_solution')->label('Proposed technical solution')->rows(6)->maxLength(10000),
                ]),
                Tab::make('Scope and delivery')->schema([
                    Textarea::make('scope_of_work')->rows(6)->maxLength(10000)->helperText('Required before review.'),
                    Repeater::make('deliverables')->simple(TextInput::make('item')->required()->maxLength(300))->defaultItems(0)->reorderable()->addActionLabel('Add deliverable'),
                    Textarea::make('methodology')->label('Delivery approach')->rows(4)->maxLength(10000),
                    Repeater::make('milestones')->schema([
                        TextInput::make('title')->required()->maxLength(200),
                        TextInput::make('timing')->maxLength(120)->placeholder('e.g. Weeks 1–3'),
                    ])->columns(2)->defaultItems(0)->reorderable()->addActionLabel('Add milestone'),
                ]),
                Tab::make('Commercial')->schema([
                    Select::make('quotation_id')->label('Quotation')->native(false)->nullable()
                        ->helperText('Only an approved quotation can be shown in the PDF.')
                        ->options(fn () => Quotation::query()->latest()->limit(100)->get()->mapWithKeys(fn ($query) => [$query->id => "{$query->reference} {$query->title} ({$query->status->label()})"])),
                    Textarea::make('pricing_summary')->rows(3)->maxLength(5000),
                    Textarea::make('commercial_terms')->rows(4)->maxLength(10000),
                    Textarea::make('assumptions')->rows(4)->maxLength(10000),
                    Textarea::make('client_responsibilities')->rows(3)->maxLength(10000),
                    Textarea::make('exclusions')->rows(3)->maxLength(10000),
                ]),
                Tab::make('Experience and next steps')->schema([
                    Select::make('projects')->label('Relevant approved engineering experience')->relationship('projects', 'title')->multiple()->preload()
                        ->options(fn () => Project::query()->get()->filter->isPubliclyVisible()->pluck('title', 'id'))
                        ->helperText('Only approved, published portfolio projects can be referenced.'),
                    Textarea::make('security_quality')->label('Security and quality approach')->rows(4)->maxLength(10000),
                    Textarea::make('next_steps')->rows(3)->maxLength(5000),
                ]),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['organisation', 'responsible', 'currentVersion']))
            ->defaultSort('updated_at', 'desc')
            ->columns([
                TextColumn::make('reference')->searchable()->weight('medium'),
                TextColumn::make('title')->searchable()->wrap()->description(fn (Proposal $r) => $r->organisation?->name),
                TextColumn::make('status')->badge()->formatStateUsing(fn (ProposalStatus $state) => $state->label())->color(fn (ProposalStatus $state) => $state->color()),
                TextColumn::make('currentVersion.version_number')->label('Approved version')->formatStateUsing(fn ($state) => $state ? "v{$state}" : null)->placeholder('—'),
                TextColumn::make('validity_on')->label('Valid until')->date('j M Y')->placeholder('—')
                    ->color(fn (Proposal $r) => $r->validity_on?->isPast() ? 'danger' : null),
                TextColumn::make('responsible.name')->label('Responsible')->placeholder('—'),
            ])
            ->filters([
                SelectFilter::make('status')->options(ProposalStatus::options())->multiple(),
                SelectFilter::make('proposal_type')->label('Type')->options(ProposalType::options()),
                SelectFilter::make('responsible_id')->label('Responsible')->relationship('responsible', 'name'),
            ])
            ->recordActions([EditAction::make()->label(fn (Proposal $r) => $r->isEditable() ? 'Edit' : 'Open')])
            ->emptyStateHeading('No proposals')
            ->emptyStateDescription('Prepare a proposal for an opportunity. It stays a draft until reviewed and approved.');
    }

    /** @return list<Action|ActionGroup> */
    public static function workflowActions(): array
    {
        $wf = fn () => app(ProposalWorkflow::class);

        return [
            Action::make('preview')->label('Preview PDF')->icon(Heroicon::OutlinedEye)->color('gray')
                ->url(fn (Proposal $r) => route('filament.admin.commercial-files.proposal-preview', ['proposal' => $r]))->openUrlInNewTab(),
            Action::make('submitForReview')->label('Submit for review')->icon(Heroicon::OutlinedPaperAirplane)
                ->authorize(fn () => CrmUi::can(Permission::ProposalsManage))->visible(fn (Proposal $r) => $r->isEditable())->requiresConfirmation()
                ->action(fn (Proposal $record, $livewire) => CrmUi::run(fn () => $wf()->submitForReview($record, CrmUi::user()), 'Submitted for review', $livewire)),
            Action::make('approve')->label('Approve')->icon(Heroicon::OutlinedCheckBadge)->color('success')
                ->authorize(fn () => CrmUi::can(Permission::ProposalsApprove))->visible(fn (Proposal $r) => $r->status === ProposalStatus::InReview)
                ->modalDescription('Approval freezes this content into an immutable version and generates its PDF.')
                ->schema([Textarea::make('note')->label('Approval note (optional)')->maxLength(500)])
                ->action(fn (Proposal $record, array $data, $livewire) => CrmUi::run(fn () => $wf()->approve($record, CrmUi::user(), $data['note'] ?? null), 'Approved: a new version was created', $livewire)),
            Action::make('return')->label('Return for revision')->icon(Heroicon::OutlinedArrowUturnLeft)->color('danger')
                ->authorize(fn () => CrmUi::can(Permission::ProposalsApprove))->visible(fn (Proposal $r) => $r->status === ProposalStatus::InReview)
                ->schema([Textarea::make('note')->required()->maxLength(1000)])
                ->action(fn (Proposal $record, array $data, $livewire) => CrmUi::run(fn () => $wf()->returnForRevision($record, CrmUi::user(), $data['note']), 'Returned for revision', $livewire)),
            Action::make('recordSubmission')->label('Record submission')->icon(Heroicon::OutlinedInboxArrowDown)
                ->authorize(fn () => CrmUi::can(Permission::ProposalsSubmit))->visible(fn (Proposal $r) => $r->status === ProposalStatus::Approved)
                ->modalDescription('Record that the approved version was sent to the client outside the platform. Nothing is sent from here.')
                ->schema([Textarea::make('evidence')->label('How and when it was submitted')->required()->maxLength(2000)])
                ->action(fn (Proposal $record, array $data, $livewire) => CrmUi::run(fn () => $wf()->recordSubmission($record, CrmUi::user(), $data['evidence']), 'Submission recorded', $livewire)),
            ActionGroup::make([
                Action::make('negotiation')->label('Under negotiation')->authorize(fn () => CrmUi::can(Permission::ProposalsSubmit))
                    ->visible(fn (Proposal $r) => $r->status === ProposalStatus::Submitted)->schema([Textarea::make('note')->maxLength(1000)])
                    ->action(fn (Proposal $record, array $data, $livewire) => CrmUi::run(fn () => $wf()->startNegotiation($record, CrmUi::user(), $data['note'] ?? null), 'Marked under negotiation', $livewire)),
                Action::make('accepted')->label('Record acceptance')->color('success')->authorize(fn () => CrmUi::can(Permission::ProposalsSubmit))
                    ->visible(fn (Proposal $r) => in_array($r->status, [ProposalStatus::Submitted, ProposalStatus::UnderNegotiation], true))
                    ->modalDescription('Acceptance does not create or sign a contract. Register the contract separately once executed.')
                    ->schema([Textarea::make('evidence')->label('Written acceptance (who, when, reference)')->required()->maxLength(2000)])
                    ->action(fn (Proposal $record, array $data, $livewire) => CrmUi::run(fn () => $wf()->recordAcceptance($record, CrmUi::user(), $data['evidence']), 'Acceptance recorded', $livewire)),
                Action::make('rejected')->label('Record rejection')->color('gray')->authorize(fn () => CrmUi::can(Permission::ProposalsSubmit))
                    ->visible(fn (Proposal $r) => in_array($r->status, [ProposalStatus::Submitted, ProposalStatus::UnderNegotiation], true))
                    ->schema([Textarea::make('reason')->required()->maxLength(1000)])
                    ->action(fn (Proposal $record, array $data, $livewire) => CrmUi::run(fn () => $wf()->recordRejection($record, CrmUi::user(), $data['reason']), 'Rejection recorded', $livewire)),
                Action::make('revise')->label('Start a revision')->authorize(fn () => CrmUi::can(Permission::ProposalsManage))
                    ->visible(fn (Proposal $r) => in_array($r->status, [ProposalStatus::Approved, ProposalStatus::Submitted, ProposalStatus::UnderNegotiation], true))
                    ->modalDescription('Approved and submitted versions stay as they are. The new version needs fresh approval.')
                    ->schema([Textarea::make('change_summary')->label('What will change')->required()->maxLength(500)])
                    ->action(fn (Proposal $record, array $data, $livewire) => CrmUi::run(fn () => $wf()->revise($record, CrmUi::user(), $data['change_summary']), 'Revision started', $livewire)),
                Action::make('withdraw')->label('Withdraw')->color('danger')->authorize(fn () => CrmUi::can(Permission::ProposalsSubmit))
                    ->visible(fn (Proposal $r) => ! in_array($r->status, [ProposalStatus::Accepted, ProposalStatus::Rejected, ProposalStatus::Withdrawn, ProposalStatus::Expired], true))
                    ->schema([Textarea::make('reason')->required()->maxLength(1000)])
                    ->action(fn (Proposal $record, array $data, $livewire) => CrmUi::run(fn () => $wf()->withdraw($record, CrmUi::user(), $data['reason']), 'Withdrawn', $livewire)),
            ])->label('More')->button()->color('gray'),
        ];
    }

    public static function blockersEntry(): TextEntry
    {
        return TextEntry::make('blockers')->hiddenLabel()->state(fn (Proposal $record) => app(ProposalWorkflow::class)->blockers($record))
            ->listWithLineBreaks()->color('danger');
    }

    public static function getRelations(): array
    {
        return [RelationManagers\VersionsRelationManager::class, RelationManagers\EventsRelationManager::class];
    }

    public static function getGloballySearchableAttributes(): array
    {
        return ['reference', 'title'];
    }

    public static function getGlobalSearchResultDetails(Model $record): array
    {
        return $record instanceof Proposal ? ['Status' => $record->status->label()] : [];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListProposals::route('/'),
            'create' => Pages\CreateProposal::route('/create'),
            'edit' => Pages\EditProposal::route('/{record}/edit'),
        ];
    }
}

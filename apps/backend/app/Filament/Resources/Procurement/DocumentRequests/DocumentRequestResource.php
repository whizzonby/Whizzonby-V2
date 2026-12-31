<?php

namespace App\Filament\Resources\Procurement\DocumentRequests;

use App\Filament\Procurement\ProcurementUi;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Permission;
use App\Modules\Procurement\DocumentRequestService;
use App\Modules\Procurement\Enums\RequestStatus;
use App\Modules\Procurement\Models\DocumentRequest;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Livewire\Component;

/**
 * Procurement → Document Requests (spec §15). Requests are reviewed by a person: nothing is
 * approved automatically. Approval issues a time-limited secure link to the requester's address;
 * documents are never attached to emails. Personal data: procurement.requests.view only.
 */
class DocumentRequestResource extends Resource
{
    protected static ?string $model = DocumentRequest::class;

    protected static ?string $slug = 'procurement/document-requests';

    protected static string|\UnitEnum|null $navigationGroup = ProcurementUi::GROUP;

    protected static ?int $navigationSort = 4;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedLockClosed;

    protected static ?string $navigationLabel = 'Document Requests';

    protected static ?string $modelLabel = 'document request';

    protected static ?string $recordTitleAttribute = 'reference';

    public static function getNavigationBadge(): ?string
    {
        if (! ProcurementUi::can(Permission::RequestsView)) {
            return null;
        }
        $pending = DocumentRequest::query()->where('status', RequestStatus::Pending)->count();

        return $pending > 0 ? (string) $pending : null;
    }

    public static function statusColor(RequestStatus $s): string
    {
        return match ($s) {
            RequestStatus::Pending => 'warning', RequestStatus::Approved => 'success',
            RequestStatus::Declined, RequestStatus::Revoked => 'danger', RequestStatus::Spam => 'gray',
        };
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->columns(3)->components([
            Section::make('Request')->columnSpan(2)->columns(2)->schema([
                TextEntry::make('reference')->copyable()->weight('bold'),
                TextEntry::make('created_at')->label('Received')->dateTime('j M Y, H:i'),
                TextEntry::make('document.title')->label('Requested document'),
                TextEntry::make('document.publishedVersion.version_label')->label('Current published version')->placeholder('None: approval not possible'),
                TextEntry::make('procurement_reference')->placeholder('Not provided'),
                TextEntry::make('status')->badge()->formatStateUsing(fn (RequestStatus $state) => $state->label())->color(fn (RequestStatus $state) => self::statusColor($state)),
                TextEntry::make('purpose')->label('Purpose of request')->columnSpanFull()->extraAttributes(['class' => 'whitespace-pre-line']),
            ]),
            Section::make('Requester')->columnSpan(1)->schema([
                TextEntry::make('full_name')->label('Name'),
                TextEntry::make('job_title')->placeholder('Not provided'),
                TextEntry::make('organisation'),
                TextEntry::make('email')->copyable(),
                TextEntry::make('country')->formatStateUsing(fn (?string $state) => $state ? config("countries.$state", $state) : null)->placeholder('Not provided'),
            ]),
            Section::make('Handling (internal)')->columnSpanFull()->columns(4)->schema([
                TextEntry::make('assignee.name')->label('Assigned to')->placeholder('Unassigned'),
                TextEntry::make('decider.name')->label('Decided by')->placeholder('—'),
                TextEntry::make('decided_at')->label('Decided')->dateTime('j M Y, H:i')->placeholder('—'),
                TextEntry::make('spam_reason')->label('Spam signal')->placeholder('—')->visible(fn (DocumentRequest $r) => $r->isSpam()),
                TextEntry::make('decision_note')->label('Decision note')->placeholder('—')->columnSpanFull(),
                TextEntry::make('internal_notes')->placeholder('No notes')->columnSpanFull()->extraAttributes(['class' => 'whitespace-pre-line']),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('reference')->searchable()->weight('medium')->copyable(),
                TextColumn::make('document.title')->label('Document')->wrap(),
                TextColumn::make('organisation')->searchable()->description(fn (DocumentRequest $r) => $r->full_name),
                TextColumn::make('status')->badge()->formatStateUsing(fn (RequestStatus $state) => $state->label())->color(fn (RequestStatus $state) => self::statusColor($state)),
                TextColumn::make('assignee.name')->label('Assigned to')->placeholder('—'),
                TextColumn::make('created_at')->label('Received')->since()->dateTimeTooltip('j M Y, H:i')->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')->options(RequestStatus::options()),
                SelectFilter::make('procurement_document_id')->label('Document')->relationship('document', 'title'),
            ])
            ->recordActions([ViewAction::make()])
            ->emptyStateHeading('No document requests')
            ->emptyStateDescription('Requests for "available on request" documents appear here for review.');
    }

    public static function approveAction(): Action
    {
        return Action::make('approve')->label('Approve and send secure link')->icon(Heroicon::OutlinedCheckCircle)->color('success')
            ->visible(fn (DocumentRequest $record) => $record->status === RequestStatus::Pending && ProcurementUi::can(Permission::RequestsDecide))
            ->modalDescription(fn (DocumentRequest $record) => "A secure download link for the current published version will be emailed to {$record->email}. The document is not attached. Anyone holding the link can use it until it expires, so keep the expiry short for sensitive documents.")
            ->schema([
                TextInput::make('ttl_days')->label('Link valid for (days)')->numeric()->minValue(1)->maxValue(90)->required()
                    ->default((int) config('whizzonby.procurement.access.ttl_days')),
                TextInput::make('max_downloads')->label('Maximum downloads')->numeric()->minValue(1)->maxValue(100)
                    ->default((int) config('whizzonby.procurement.access.max_downloads') ?: null),
                Textarea::make('note')->label('Decision note (internal)')->maxLength(1000)->rows(2),
            ])
            ->action(fn (DocumentRequest $record, array $data, Component $livewire) => ProcurementUi::run(
                fn () => app(DocumentRequestService::class)->approve($record, ProcurementUi::user(), $data['note'] ?? null, (int) $data['ttl_days'], filled($data['max_downloads'] ?? null) ? (int) $data['max_downloads'] : null),
                'Approved: the secure link has been queued for sending', $livewire));
    }

    public static function declineAction(): Action
    {
        return Action::make('decline')->label('Decline')->icon(Heroicon::OutlinedXCircle)->color('danger')
            ->visible(fn (DocumentRequest $record) => $record->status === RequestStatus::Pending && ProcurementUi::can(Permission::RequestsDecide))
            ->schema([
                Textarea::make('note')->label('Reason (internal, not sent)')->required()->maxLength(1000)->rows(2),
                Toggle::make('notify')->label('Send the requester a short, neutral decline email')->default(true),
            ])
            ->action(fn (DocumentRequest $record, array $data, Component $livewire) => ProcurementUi::run(
                fn () => app(DocumentRequestService::class)->decline($record, ProcurementUi::user(), (string) $data['note'], (bool) $data['notify']),
                'Request declined', $livewire));
    }

    public static function revokeAction(): Action
    {
        return Action::make('revoke')->label('Revoke access')->icon(Heroicon::OutlinedNoSymbol)->color('danger')
            ->visible(fn (DocumentRequest $record) => $record->status === RequestStatus::Approved && ProcurementUi::can(Permission::RequestsDecide))
            ->requiresConfirmation()
            ->modalDescription('Every link issued for this request stops working immediately.')
            ->schema([Textarea::make('reason')->required()->maxLength(600)->rows(2)])
            ->action(fn (DocumentRequest $record, array $data, Component $livewire) => ProcurementUi::run(
                fn () => app(DocumentRequestService::class)->revoke($record, ProcurementUi::user(), (string) $data['reason']),
                'Access revoked', $livewire));
    }

    public static function handlingAction(): Action
    {
        return Action::make('handling')->label('Assign / notes')->icon(Heroicon::OutlinedUserPlus)->color('gray')
            ->visible(fn () => ProcurementUi::can(Permission::RequestsView))
            ->fillForm(fn (DocumentRequest $record) => ['assigned_to' => $record->assigned_to, 'internal_notes' => $record->internal_notes])
            ->schema([
                Select::make('assigned_to')->label('Assigned to')->native(false)->nullable()
                    ->options(fn () => User::query()->active()->get()->filter(fn (User $u) => $u->can(Permission::RequestsView->value))->pluck('name', 'id')),
                Textarea::make('internal_notes')->rows(4)->maxLength(4000),
            ])
            ->action(function (DocumentRequest $record, array $data) {
                $record->update($data);
                Notification::make()->title('Saved')->success()->send();
            });
    }

    public static function getRelations(): array
    {
        return [RelationManagers\GrantsRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListDocumentRequests::route('/'),
            'view' => Pages\ViewDocumentRequest::route('/{record}'),
        ];
    }
}

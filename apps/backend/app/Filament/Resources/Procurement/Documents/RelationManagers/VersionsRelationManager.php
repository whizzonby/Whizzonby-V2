<?php

namespace App\Filament\Resources\Procurement\Documents\RelationManagers;

use App\Filament\Procurement\ProcurementUi;
use App\Modules\Identity\Permission;
use App\Modules\Procurement\DocumentStorage;
use App\Modules\Procurement\DocumentWorkflow;
use App\Modules\Procurement\Enums\ScanStatus;
use App\Modules\Procurement\Enums\VersionStatus;
use App\Modules\Procurement\Models\DocumentApproval;
use App\Modules\Procurement\Models\DocumentVersion;
use App\Modules\Procurement\Models\ProcurementDocument;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Livewire\Component;

/**
 * Versions of a procurement document, and the whole document workflow (spec §13–§14):
 * upload (quarantined) → security review → submit → approve → publish, plus return, withdraw and
 * archive. Every step is enforced by DocumentWorkflow; this screen only offers what applies.
 */
class VersionsRelationManager extends RelationManager
{
    protected static string $relationship = 'versions';

    protected static ?string $title = 'Versions';

    public function isReadOnly(): bool
    {
        return false;
    }

    public function table(Table $table): Table
    {
        return $table
            ->defaultSort('version_number', 'desc')
            ->columns([
                TextColumn::make('version_label')->label('Version')->weight('medium')
                    ->description(fn (DocumentVersion $v) => $v->source === 'generated' ? 'Generated' : $v->original_filename),
                TextColumn::make('status')->badge()->formatStateUsing(fn (VersionStatus $state) => $state->label())
                    ->color(fn (VersionStatus $state) => self::statusColor($state)),
                TextColumn::make('scan_status')->label('Security review')->badge()->formatStateUsing(fn (ScanStatus $state) => $state->label())
                    ->color(fn (ScanStatus $state) => match ($state) {
                        ScanStatus::Cleared => 'success', ScanStatus::Rejected => 'danger', ScanStatus::Quarantined => 'warning',
                    })
                    ->description(fn (DocumentVersion $v) => $v->content_flags ? 'Flags: '.implode(', ', $v->content_flags) : null),
                TextColumn::make('issue_date')->label('Issued')->date('j M Y')->placeholder('—'),
                TextColumn::make('review_date')->label('Review')->date('j M Y')->placeholder('—'),
                TextColumn::make('expiry_date')->label('Expires')->date('j M Y')->placeholder('—'),
                TextColumn::make('sha256')->label('SHA-256')->limit(12)->copyable()->fontFamily('mono')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('size_bytes')->label('Size')->formatStateUsing(fn (int $state) => number_format($state / 1024, 0).' KB')->toggleable(),
                TextColumn::make('approver.name')->label('Approved by')->placeholder('—'),
            ])
            ->headerActions([self::uploadAction()])
            ->recordActions([
                self::step('submit', 'Submit for approval', Heroicon::OutlinedPaperAirplane, 'primary', Permission::DocumentsManage, [VersionStatus::Draft, VersionStatus::Returned],
                    fn (DocumentVersion $v, array $d) => app(DocumentWorkflow::class)->submit($v, ProcurementUi::user(), $d['note'] ?? null), 'Submitted for approval'),
                self::securityReviewAction(),
                self::step('approve', 'Approve', Heroicon::OutlinedCheckBadge, 'success', Permission::DocumentsApprove, [VersionStatus::InReview],
                    fn (DocumentVersion $v, array $d) => app(DocumentWorkflow::class)->approve($v, ProcurementUi::user(), $d['note'] ?? null), 'Version approved',
                    'You confirm the document is accurate and suitable for its visibility. Approved files can never be changed.'),
                self::step('publish', 'Publish', Heroicon::OutlinedGlobeAlt, 'success', Permission::DocumentsPublish, [VersionStatus::Approved],
                    fn (DocumentVersion $v, array $d) => app(DocumentWorkflow::class)->publish($v, ProcurementUi::user(), $d['note'] ?? null), 'Version published',
                    'This version becomes the one distributed. Any previously published version is superseded and its access links stop working.'),
                ActionGroup::make([
                    self::downloadAction(),
                    self::historyAction(),
                    self::editDatesAction(),
                    self::step('return', 'Return for revision', Heroicon::OutlinedArrowUturnLeft, 'warning', Permission::DocumentsManage, [VersionStatus::InReview, VersionStatus::Approved],
                        fn (DocumentVersion $v, array $d) => app(DocumentWorkflow::class)->returnForRevision($v, ProcurementUi::user(), (string) ($d['note'] ?? '')), 'Returned for revision', null, true),
                    self::step('withdraw', 'Withdraw', Heroicon::OutlinedNoSymbol, 'danger', Permission::DocumentsPublish, [VersionStatus::Published, VersionStatus::Approved],
                        fn (DocumentVersion $v, array $d) => app(DocumentWorkflow::class)->withdraw($v, ProcurementUi::user(), (string) ($d['note'] ?? '')), 'Version withdrawn',
                        'The version stops being distributed immediately and every access link to it is revoked.', true),
                    self::step('archive', 'Archive', Heroicon::OutlinedArchiveBox, 'gray', Permission::DocumentsPublish,
                        [VersionStatus::Draft, VersionStatus::Returned, VersionStatus::Approved, VersionStatus::Superseded, VersionStatus::Withdrawn, VersionStatus::Expired],
                        fn (DocumentVersion $v, array $d) => app(DocumentWorkflow::class)->archive($v, ProcurementUi::user(), $d['note'] ?? null), 'Version archived'),
                ]),
            ])
            ->emptyStateHeading('No versions yet')
            ->emptyStateDescription('Upload the first version as a PDF. It starts in quarantine until a security review is recorded.');
    }

    public static function statusColor(VersionStatus $state): string
    {
        return match ($state) {
            VersionStatus::Published => 'success',
            VersionStatus::Approved => 'info',
            VersionStatus::InReview, VersionStatus::Returned => 'warning',
            VersionStatus::Withdrawn, VersionStatus::Expired => 'danger',
            default => 'gray',
        };
    }

    private static function uploadAction(): Action
    {
        return Action::make('upload')->label('Upload new version')->icon(Heroicon::OutlinedArrowUpTray)
            ->visible(fn () => ProcurementUi::can(Permission::DocumentsManage))
            ->schema([
                FileUpload::make('file')->label('PDF file')->required()->storeFiles(false)
                    ->acceptedFileTypes(['application/pdf'])->maxSize(DocumentStorage::MAX_BYTES / 1024)
                    ->helperText('PDF only, up to 20 MB, without scripts, attachments or interactive forms. The upload is quarantined until a security review is recorded.'),
                TextInput::make('version_label')->label('Version')->maxLength(24)->placeholder('e.g. 1.0'),
                DatePicker::make('issue_date')->required()->default(today()),
                DatePicker::make('review_date'),
                DatePicker::make('expiry_date')->after('issue_date'),
                Textarea::make('change_summary')->label('What changed')->required()->maxLength(2000)->rows(2),
            ])
            ->action(function (array $data, RelationManager $livewire) {
                /** @var ProcurementDocument $document */
                $document = $livewire->getOwnerRecord();
                ProcurementUi::run(fn () => app(DocumentStorage::class)->storeUpload($document, $data['file'], [
                    'version_label' => filled($data['version_label'] ?? null) ? $data['version_label'] : null,
                    'issue_date' => $data['issue_date'] ?? null,
                    'review_date' => $data['review_date'] ?? null,
                    'expiry_date' => $data['expiry_date'] ?? null,
                    'change_summary' => $data['change_summary'] ?? null,
                ], ProcurementUi::user()), 'Version uploaded and quarantined for security review', $livewire);
            });
    }

    /** @param list<VersionStatus> $from */
    private static function step(string $name, string $label, Heroicon $icon, string $color, Permission $permission, array $from, callable $run, string $done, ?string $description = null, bool $noteRequired = false): Action
    {
        return Action::make($name)->label($label)->icon($icon)->color($color)
            ->visible(fn (DocumentVersion $record) => in_array($record->status, $from, true) && ProcurementUi::can($permission))
            ->requiresConfirmation()
            ->modalDescription(function (DocumentVersion $record) use ($name, $description) {
                if ($name === 'approve') {
                    $blockers = app(DocumentWorkflow::class)->approvalBlockers($record->loadMissing('document'));
                    if ($blockers !== []) {
                        return "This version can't be approved yet:\n• ".implode("\n• ", $blockers);
                    }
                }

                return $description;
            })
            ->schema([Textarea::make('note')->label($noteRequired ? 'Reason' : 'Note (optional)')->required($noteRequired)->maxLength(1000)->rows(2)])
            ->action(fn (DocumentVersion $record, array $data, Component $livewire) => ProcurementUi::run(fn () => $run($record, $data), $done, $livewire));
    }

    private static function securityReviewAction(): Action
    {
        return Action::make('securityReview')->label('Record security review')->icon(Heroicon::OutlinedShieldCheck)->color('warning')
            ->visible(fn (DocumentVersion $record) => $record->scan_status === ScanStatus::Quarantined && ProcurementUi::can(Permission::DocumentsSecurityReview))
            ->modalDescription('No malware scanner is available, so a person must check the file. Download it in an isolated viewer, confirm it is the expected document with no scripts, attachments or unexpected links, and compare its checksum with the source.')
            ->schema([
                Radio::make('outcome')->options(['cleared' => 'Cleared: the file is safe to distribute', 'rejected' => 'Rejected: do not use this file'])->required(),
                Textarea::make('note')->label('What did you check?')->required()->maxLength(600)->rows(3),
            ])
            ->action(fn (DocumentVersion $record, array $data, Component $livewire) => ProcurementUi::run(
                fn () => app(DocumentWorkflow::class)->recordSecurityReview($record, ProcurementUi::user(), $data['outcome'] === 'cleared', (string) $data['note']),
                'Security review recorded', $livewire));
    }

    private static function downloadAction(): Action
    {
        return Action::make('download')->label('Download')->icon(Heroicon::OutlinedArrowDownTray)->color('gray')
            ->url(fn (DocumentVersion $record) => route('filament.admin.procurement-files.version', ['uuid' => $record->uuid]))
            ->openUrlInNewTab();
    }

    private static function editDatesAction(): Action
    {
        return Action::make('editDetails')->label('Edit details')->icon(Heroicon::OutlinedPencilSquare)->color('gray')
            ->visible(fn (DocumentVersion $record) => in_array($record->status, [VersionStatus::Draft, VersionStatus::Returned], true) && ProcurementUi::can(Permission::DocumentsManage))
            ->fillForm(fn (DocumentVersion $record) => $record->only(['version_label', 'issue_date', 'review_date', 'expiry_date', 'change_summary']))
            ->schema([
                TextInput::make('version_label')->label('Version')->required()->maxLength(24),
                DatePicker::make('issue_date')->required(),
                DatePicker::make('review_date'),
                DatePicker::make('expiry_date'),
                Textarea::make('change_summary')->maxLength(2000)->rows(2),
            ])
            ->action(fn (DocumentVersion $record, array $data) => ProcurementUi::run(fn () => $record->update($data), 'Version details saved'));
    }

    private static function historyAction(): Action
    {
        return Action::make('history')->label('Approval history')->icon(Heroicon::OutlinedClock)->color('gray')
            ->modalSubmitAction(false)->modalCancelActionLabel('Close')
            ->schema(fn (DocumentVersion $record) => [
                TextEntry::make('sha')->label('File checksum (SHA-256)')->state($record->sha256)->fontFamily('mono')->copyable(),
                TextEntry::make('uploaded')->label('Uploaded')->state(($record->uploader->name ?? 'System').', '.$record->created_at->format('j M Y, H:i')),
                TextEntry::make('reviewed')->label('Security review')->state($record->security_reviewed_at
                    ? ($record->securityReviewer->name ?? '—').', '.$record->security_reviewed_at->format('j M Y, H:i').': '.$record->security_review_note
                    : ($record->security_review_note ?? 'Not yet reviewed')),
                RepeatableEntry::make('events')->label('Workflow events')->state($record->approvals()->with('user')->get()->map(fn (DocumentApproval $a) => [
                    'when' => $a->created_at->format('j M Y, H:i'),
                    'who' => $a->user->name ?? 'System',
                    'what' => ucfirst(str_replace('_', ' ', $a->action)).($a->note ? ": {$a->note}" : ''),
                ])->all())->schema([
                    TextEntry::make('when')->hiddenLabel(),
                    TextEntry::make('who')->hiddenLabel(),
                    TextEntry::make('what')->hiddenLabel(),
                ])->columns(3)->placeholder('No workflow events yet'),
            ]);
    }

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return ProcurementUi::can(Permission::DocumentsView);
    }

    public function form(Schema $schema): Schema
    {
        return $schema;
    }
}

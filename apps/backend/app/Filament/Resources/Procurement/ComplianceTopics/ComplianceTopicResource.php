<?php

namespace App\Filament\Resources\Procurement\ComplianceTopics;

use App\Filament\Procurement\ProcurementUi;
use App\Modules\Identity\Permission;
use App\Modules\Procurement\Enums\ComplianceBasis;
use App\Modules\Procurement\Enums\ComplianceStatus;
use App\Modules\Procurement\Models\ComplianceTopic;
use App\Modules\Procurement\PublicProcurement;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\EditAction;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Validation\ValidationException;

/**
 * Procurement → Compliance Statements (spec §17). Each statement on the compliance page is
 * approved and published individually and states its basis, so policies and internal
 * commitments are never presented as certification. Editing an approved statement unpublishes it.
 */
class ComplianceTopicResource extends Resource
{
    protected static ?string $model = ComplianceTopic::class;

    protected static ?string $slug = 'procurement/compliance';

    protected static string|\UnitEnum|null $navigationGroup = ProcurementUi::GROUP;

    protected static ?int $navigationSort = 11;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedScale;

    protected static ?string $navigationLabel = 'Compliance Statements';

    protected static ?string $modelLabel = 'compliance statement';

    protected static ?string $recordTitleAttribute = 'title';

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            Section::make()->columnSpanFull()->schema([
                Callout::make('Describe what is actually in place')
                    ->description('Never imply ISO 27001, ISO 9001, Cyber Essentials, SOC 2, PCI DSS, "GDPR certification" or security clearance. Independently issued credentials are shown from Certifications & Credentials once verified. Changing an approved statement takes it off the website until it is approved again.')
                    ->warning(),
            ]),
            TextInput::make('title')->required()->maxLength(160),
            TextInput::make('key')->required()->maxLength(60)->unique(ignoreRecord: true)->regex('/^[a-z0-9]+(?:-[a-z0-9]+)*$/'),
            Select::make('basis')->options(ComplianceBasis::options())->required()->native(false)
                ->helperText('Shown publicly next to the statement.'),
            Select::make('procurement_document_id')->label('Related document (e.g. the approved policy)')->relationship('document', 'title')->searchable()->preload()->nullable(),
            Textarea::make('summary')->required()->maxLength(600)->rows(2)->columnSpanFull(),
            RichEditor::make('body')->columnSpanFull()
                ->toolbarButtons([['bold', 'italic', 'link'], ['bulletList', 'orderedList'], ['undo', 'redo']]),
            TextInput::make('display_order')->numeric()->minValue(0)->maxValue(1000)->default(0),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('display_order')
            ->columns([
                TextColumn::make('title')->weight('medium')->description(fn (ComplianceTopic $t) => $t->summary)->wrap(),
                TextColumn::make('basis')->badge()->color('gray')->formatStateUsing(fn (ComplianceBasis $state) => $state->label()),
                TextColumn::make('status')->badge()->formatStateUsing(fn (ComplianceStatus $state) => $state->label())
                    ->color(fn (ComplianceStatus $state) => match ($state) {
                        ComplianceStatus::Published => 'success', ComplianceStatus::Approved => 'info', default => 'gray',
                    }),
                TextColumn::make('approver.name')->label('Approved by')->placeholder('—'),
            ])
            ->recordActions([
                EditAction::make(),
                ActionGroup::make([self::approveAction(), self::publishAction(), self::unpublishAction()]),
            ])
            ->emptyStateHeading('No compliance statements')
            ->emptyStateDescription('Statements appear on the public compliance page only once approved and published.');
    }

    private static function approveAction(): Action
    {
        return Action::make('approve')->label('Approve')->icon(Heroicon::OutlinedCheckBadge)->color('success')
            ->visible(fn (ComplianceTopic $record) => $record->status === ComplianceStatus::Draft && ProcurementUi::can(Permission::ProcurementVerify))
            ->requiresConfirmation()
            ->modalDescription(fn (ComplianceTopic $record) => $record->approvalBlockers() === []
                ? 'You confirm the statement is accurate and describes what is actually in place. Your name and the date are recorded.'
                : "This statement can't be approved yet:\n• ".implode("\n• ", $record->approvalBlockers()))
            ->action(fn (ComplianceTopic $record) => ProcurementUi::run(function () use ($record) {
                if ($record->approvalBlockers() !== []) {
                    throw ValidationException::withMessages(['approval' => $record->approvalBlockers()]);
                }
                $record->forceFill(['status' => ComplianceStatus::Approved, 'approved_by' => auth()->id(), 'approved_at' => now(),
                    'approved_fingerprint' => $record->fingerprint()])->save();
            }, 'Statement approved'));
    }

    private static function publishAction(): Action
    {
        return Action::make('publish')->label('Publish')->icon(Heroicon::OutlinedGlobeAlt)->color('success')
            ->visible(fn (ComplianceTopic $record) => $record->status === ComplianceStatus::Approved && ProcurementUi::can(Permission::DocumentsPublish))
            ->requiresConfirmation()
            ->action(fn (ComplianceTopic $record) => ProcurementUi::run(function () use ($record) {
                if ($record->approved_fingerprint !== $record->fingerprint()) {
                    throw ValidationException::withMessages(['approval' => 'The statement changed after approval. Approve it again.']);
                }
                $record->forceFill(['status' => ComplianceStatus::Published, 'published_at' => now()])->save();
                PublicProcurement::bump();
            }, 'Statement published'));
    }

    private static function unpublishAction(): Action
    {
        return Action::make('unpublish')->label('Unpublish')->icon(Heroicon::OutlinedEyeSlash)->color('warning')
            ->visible(fn (ComplianceTopic $record) => $record->status === ComplianceStatus::Published && ProcurementUi::can(Permission::DocumentsPublish))
            ->requiresConfirmation()
            ->action(fn (ComplianceTopic $record) => ProcurementUi::run(fn () => $record->forceFill(['status' => ComplianceStatus::Approved, 'published_at' => null])->save(), 'Statement unpublished'));
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListComplianceTopics::route('/'),
            'create' => Pages\CreateComplianceTopic::route('/create'),
            'edit' => Pages\EditComplianceTopic::route('/{record}/edit'),
        ];
    }
}

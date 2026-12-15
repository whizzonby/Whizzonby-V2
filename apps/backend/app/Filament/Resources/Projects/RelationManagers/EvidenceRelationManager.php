<?php

namespace App\Filament\Resources\Projects\RelationManagers;

use App\Modules\Identity\Permission;
use App\Modules\Portfolio\EvidenceType;
use App\Modules\Portfolio\Models\ProjectEvidence;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Private evidence (spec §6). Only users with portfolio.evidence see this tab at all.
 * Files go to the private `evidence` disk and are only downloadable through this action.
 */
class EvidenceRelationManager extends RelationManager
{
    protected static string $relationship = 'evidence';

    protected static ?string $title = 'Evidence (private)';

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return (bool) auth()->user()?->can(Permission::PortfolioEvidence->value);
    }

    public function isReadOnly(): bool
    {
        return false;
    }

    public function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            Select::make('type')->options(EvidenceType::options())->required()->native(false),
            TextInput::make('title')->required()->maxLength(160),
            Textarea::make('reference')->label('Reference (link, repository, record ID)')->maxLength(2000)->rows(2)->columnSpanFull()
                ->helperText('Private. Never published. Avoid pasting passwords or access tokens.'),
            FileUpload::make('file_path')->label('File (optional)')->disk(ProjectEvidence::DISK)->directory('projects')
                ->visibility('private')->storeFileNamesIn('file_name')->maxSize(10240)
                ->acceptedFileTypes(['application/pdf', 'image/png', 'image/jpeg', 'image/webp', 'text/plain', 'text/markdown'])
                ->columnSpanFull()->helperText('PDF, image or text, up to 10 MB. Stored privately.'),
            Textarea::make('notes')->maxLength(2000)->rows(2)->columnSpanFull(),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('type')->formatStateUsing(fn (EvidenceType $state) => $state->label())->badge()->color('gray'),
                TextColumn::make('title')->wrap(),
                TextColumn::make('file_name')->label('File')->placeholder('—'),
                TextColumn::make('verified_at')->label('Verified')->dateTime('j M Y')->placeholder('Not verified')
                    ->description(fn (ProjectEvidence $record) => $record->verifier?->name),
            ])
            ->headerActions([CreateAction::make()->label('Add evidence')])
            ->recordActions([
                Action::make('verify')->label('Mark verified')->icon(Heroicon::OutlinedCheckCircle)->color('success')
                    ->visible(fn (ProjectEvidence $record) => $record->verified_at === null)
                    ->requiresConfirmation()->modalDescription('Confirm you have checked this evidence and it supports the project\'s claims. Your name and the date are recorded.')
                    ->action(function (ProjectEvidence $record) {
                        $record->forceFill(['verified_at' => now(), 'verified_by' => auth()->id()])->save();
                        Notification::make()->title('Evidence verified')->success()->send();
                    }),
                Action::make('download')->icon(Heroicon::OutlinedArrowDownTray)->color('gray')
                    ->visible(fn (ProjectEvidence $record) => $record->file_path !== null)
                    ->action(fn (ProjectEvidence $record): StreamedResponse => Storage::disk(ProjectEvidence::DISK)
                        ->download((string) $record->file_path, $record->file_name ?? basename((string) $record->file_path))),
                EditAction::make(),
                DeleteAction::make(),
            ])
            ->emptyStateHeading('No evidence yet')
            ->emptyStateDescription('A project can\'t be approved until at least one piece of evidence is added and verified.');
    }
}

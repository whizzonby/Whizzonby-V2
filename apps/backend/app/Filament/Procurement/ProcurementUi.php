<?php

namespace App\Filament\Procurement;

use App\Modules\Identity\Models\User;
use App\Modules\Identity\Permission;
use App\Modules\Procurement\Enums\VerificationStatus;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;
use Livewire\Component;

/**
 * Shared admin building blocks for the procurement screens. Visibility of actions is a
 * convenience; the models, policies and workflow services enforce every rule on the server.
 */
final class ProcurementUi
{
    public const GROUP = 'Procurement';

    public static function user(): User
    {
        $user = auth()->user();
        if (! $user instanceof User) {
            throw new AuthorizationException;
        }

        return $user;
    }

    public static function can(Permission $permission): bool
    {
        return (bool) auth()->user()?->can($permission->value);
    }

    /** Private evidence upload (PDF or image, 10 MB) on the non-public evidence disk. */
    public static function evidenceUpload(string $directory): FileUpload
    {
        return FileUpload::make('evidence_path')->label('Evidence (private)')
            ->disk('procurement_evidence')->directory($directory)->visibility('private')
            ->storeFileNamesIn('evidence_filename')->maxSize(10240)
            ->acceptedFileTypes(['application/pdf', 'image/png', 'image/jpeg'])
            ->helperText('Certificate, confirmation email saved as PDF, or screenshot. PDF, PNG or JPEG, up to 10 MB. Never published.')
            ->columnSpanFull();
    }

    public static function responsibleSelect(string $name = 'responsible_user_id', Permission $permission = Permission::ProcurementView): Select
    {
        return Select::make($name)->label('Responsible staff member')
            ->options(fn () => User::query()->active()->orderBy('name')->get()
                ->filter(fn (User $u) => $u->can($permission->value))->pluck('name', 'id'))
            ->native(false)->searchable()->nullable();
    }

    public static function verificationColumn(): TextColumn
    {
        return TextColumn::make('verification_status')->label('Verification')->badge()
            ->formatStateUsing(fn (VerificationStatus $state) => $state->label())
            ->color(fn (VerificationStatus $state) => $state === VerificationStatus::Verified ? 'success' : 'warning')
            ->icon(fn (VerificationStatus $state) => $state === VerificationStatus::Verified ? Heroicon::OutlinedCheckBadge : Heroicon::OutlinedExclamationTriangle);
    }

    /** Marks a supplier record verified after the reviewer confirms they checked the evidence. */
    public static function verifyAction(): Action
    {
        return Action::make('verify')
            ->label('Mark verified')->icon(Heroicon::OutlinedCheckBadge)->color('success')
            ->visible(fn (Model $record) => $record->getAttribute('verification_status') !== VerificationStatus::Verified && self::can(Permission::ProcurementVerify))
            ->requiresConfirmation()
            ->modalDescription('Confirm you have checked this record against its evidence (for example the issuer\'s register or the original document). Your name and the date are recorded. Changing a key detail later removes the verification automatically.')
            ->action(function (Model $record) {
                if (blank($record->getAttribute('evidence_path')) && blank($record->getAttribute('verification_url'))) {
                    Notification::make()->title('Add evidence first')->body('Upload the evidence (or, for credentials, a verification link) before verifying.')->danger()->send();

                    return;
                }
                $record->setAttribute('verification_status', VerificationStatus::Verified);
                $record->save();
                Notification::make()->title('Verified')->success()->send();
            });
    }

    public static function unverifyAction(): Action
    {
        return Action::make('unverify')
            ->label('Remove verification')->icon(Heroicon::OutlinedXCircle)->color('gray')
            ->visible(fn (Model $record) => $record->getAttribute('verification_status') === VerificationStatus::Verified && self::can(Permission::ProcurementVerify))
            ->requiresConfirmation()
            ->action(function (Model $record) {
                $record->setAttribute('verification_status', VerificationStatus::Unverified);
                $record->save();
                Notification::make()->title('Verification removed: the record is no longer public')->success()->send();
            });
    }

    public static function evidenceDownloadAction(string $type): Action
    {
        return Action::make('downloadEvidence')
            ->label('Download evidence')->icon(Heroicon::OutlinedArrowDownTray)->color('gray')
            ->visible(fn (Model $record) => filled($record->getAttribute('evidence_path'))
                && (self::can(Permission::ProcurementManage) || self::can(Permission::ProcurementVerify)))
            ->url(fn (Model $record) => route('filament.admin.procurement-files.evidence', ['type' => $type, 'id' => $record->getKey()]))
            ->openUrlInNewTab();
    }

    /** Runs a workflow step and reports the outcome as a notification. */
    public static function run(callable $callback, string $done, ?Component $livewire = null): bool
    {
        try {
            $callback();
            Notification::make()->title($done)->success()->send();
            $livewire?->dispatch('$refresh');

            return true;
        } catch (ValidationException $e) {
            Notification::make()->title('Not possible yet')->body(implode("\n", Arr::flatten($e->errors())))->danger()->persistent()->send();
        } catch (AuthorizationException $e) {
            Notification::make()->title('Not permitted')->body($e->getMessage())->danger()->send();
        }

        return false;
    }
}

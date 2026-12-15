<?php

namespace App\Filament\Resources\Projects\Pages;

use App\Filament\Portfolio\WorkflowActions;
use App\Filament\Resources\Projects\ProjectResource;
use App\Modules\Portfolio\Models\Project;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;

/**
 * @property Project $record
 */
class EditProject extends EditRecord
{
    protected static string $resource = ProjectResource::class;

    protected function getHeaderActions(): array
    {
        return WorkflowActions::make();
    }

    /**
     * Relationship fields (technologies, services, industries) are saved after the model, so the
     * approval is checked again once everything is stored.
     */
    protected function afterSave(): void
    {
        if ($this->record->refresh()->reconcileApproval()) {
            Notification::make()->title('Approval reset')
                ->body('Approved claims changed, so the project was taken off the website and returned to Draft. Submit it for review again.')
                ->warning()->persistent()->send();
            $this->refreshFormData(['publication_status', 'approved_at', 'approval_reset_at']);
        }
    }
}

<?php

namespace App\Filament\Resources\Commercial\Proposals\Pages;

use App\Filament\Resources\Commercial\Proposals\ProposalResource;
use App\Modules\Commercial\Models\Proposal;
use Filament\Resources\Pages\EditRecord;

class EditProposal extends EditRecord
{
    protected static string $resource = ProposalResource::class;

    protected function getHeaderActions(): array
    {
        return ProposalResource::workflowActions();
    }

    /** Locked proposals show the form read-only and can't be saved. */
    protected function getFormActions(): array
    {
        $record = $this->getRecord();

        return $record instanceof Proposal && $record->isEditable() ? parent::getFormActions() : [];
    }
}

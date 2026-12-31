<?php

namespace App\Filament\Resources\Commercial\Proposals\Pages;

use App\Filament\Resources\Commercial\Proposals\ProposalResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListProposals extends ListRecords
{
    protected static string $resource = ProposalResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}

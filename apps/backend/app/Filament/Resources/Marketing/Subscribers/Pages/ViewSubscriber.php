<?php

namespace App\Filament\Resources\Marketing\Subscribers\Pages;

use App\Filament\Resources\Marketing\Subscribers\SubscriberResource;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;

class ViewSubscriber extends ViewRecord
{
    protected static string $resource = SubscriberResource::class;

    protected function getHeaderActions(): array
    {
        return [EditAction::make()];
    }
}

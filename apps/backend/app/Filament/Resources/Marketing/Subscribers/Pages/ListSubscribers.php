<?php

namespace App\Filament\Resources\Marketing\Subscribers\Pages;

use App\Filament\Resources\Marketing\Subscribers\SubscriberResource;
use Filament\Resources\Pages\ListRecords;

class ListSubscribers extends ListRecords
{
    protected static string $resource = SubscriberResource::class;
}

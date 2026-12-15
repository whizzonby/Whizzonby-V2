<?php

namespace App\Filament\Resources\Enquiries\Pages;

use App\Filament\Resources\Enquiries\EnquiryResource;
use App\Modules\Enquiries\EnquiryStatus;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

class ListEnquiries extends ListRecords
{
    protected static string $resource = EnquiryResource::class;

    public function getTabs(): array
    {
        return [
            'open' => Tab::make('Open')->modifyQueryUsing(fn (Builder $query) => $query->whereIn('status', [EnquiryStatus::New, EnquiryStatus::UnderReview])),
            'all' => Tab::make('All (excluding spam)')->modifyQueryUsing(fn (Builder $query) => $query->where('status', '!=', EnquiryStatus::Spam)),
            'spam' => Tab::make('Spam')->modifyQueryUsing(fn (Builder $query) => $query->where('status', EnquiryStatus::Spam)),
        ];
    }
}

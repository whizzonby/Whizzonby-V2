<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\Enquiries\EnquiryResource;
use App\Modules\Enquiries\EnquiryCategory;
use App\Modules\Enquiries\EnquiryStatus;
use App\Modules\Enquiries\Models\Enquiry;
use App\Modules\Identity\Permission;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;

class RecentEnquiriesWidget extends TableWidget
{
    protected int|string|array $columnSpan = 1;

    protected static ?string $heading = 'Recent enquiries';

    public static function canView(): bool
    {
        return (bool) auth()->user()?->can(Permission::EnquiriesView->value);
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(Enquiry::query()->where('status', '!=', EnquiryStatus::Spam)->latest('created_at')->latest('id'))
            ->paginated([5])->defaultPaginationPageOption(5)
            ->recordUrl(fn (Enquiry $record) => EnquiryResource::getUrl('view', ['record' => $record]))
            ->columns([
                TextColumn::make('reference')->weight('medium'),
                TextColumn::make('category')->formatStateUsing(fn (EnquiryCategory $state) => $state->label()),
                TextColumn::make('status')->badge()->formatStateUsing(fn (EnquiryStatus $state) => $state->label())->color(fn (EnquiryStatus $state) => $state->color()),
                TextColumn::make('created_at')->label('Received')->since(),
            ])
            ->emptyStateHeading('No enquiries yet');
    }
}

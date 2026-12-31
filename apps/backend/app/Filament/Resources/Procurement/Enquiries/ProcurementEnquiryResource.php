<?php

namespace App\Filament\Resources\Procurement\Enquiries;

use App\Filament\Procurement\ProcurementUi;
use App\Filament\Resources\Enquiries\EnquiryResource;
use App\Modules\Enquiries\EnquiryCategory;
use BackedEnum;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;

/**
 * Procurement → Procurement Enquiries (spec §26, §33): a filtered view of the existing
 * Enquiries resource, so there is one enquiry store, one set of permissions and one retention
 * process. Procurement details are shown by the shared infolist.
 */
class ProcurementEnquiryResource extends EnquiryResource
{
    protected static ?string $slug = 'procurement/enquiries';

    protected static string|\UnitEnum|null $navigationGroup = ProcurementUi::GROUP;

    protected static ?int $navigationSort = 3;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChatBubbleLeftRight;

    protected static ?string $navigationLabel = 'Procurement Enquiries';

    protected static ?string $modelLabel = 'procurement enquiry';

    public static function getNavigationBadge(): ?string
    {
        return null;
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->where('category', EnquiryCategory::Procurement)->with('procurementDetail');
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListProcurementEnquiries::route('/'),
            'view' => Pages\ViewProcurementEnquiry::route('/{record}'),
        ];
    }
}

<?php

namespace App\Filament\Resources\Procurement\Enquiries\Pages;

use App\Filament\Resources\Enquiries\Pages\ListEnquiries;
use App\Filament\Resources\Procurement\Enquiries\ProcurementEnquiryResource;

class ListProcurementEnquiries extends ListEnquiries
{
    protected static string $resource = ProcurementEnquiryResource::class;
}

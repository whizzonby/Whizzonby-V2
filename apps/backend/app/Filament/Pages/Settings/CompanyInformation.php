<?php

namespace App\Filament\Pages\Settings;

use BackedEnum;
use Filament\Support\Icons\Heroicon;

class CompanyInformation extends ManageSettings
{
    protected static array $groups = ['company', 'system'];

    protected static ?string $title = 'Company Information';

    protected static ?string $slug = 'settings/company';

    protected static ?int $navigationSort = 10;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingOffice2;
}

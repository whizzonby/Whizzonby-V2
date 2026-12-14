<?php

namespace App\Filament\Pages\Settings;

use BackedEnum;
use Filament\Support\Icons\Heroicon;

class LegalInformation extends ManageSettings
{
    protected static array $groups = ['legal'];

    protected static ?string $title = 'Legal Information';

    protected static ?string $slug = 'settings/legal';

    protected static ?int $navigationSort = 20;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedScale;
}

<?php

namespace App\Filament\Pages\Settings;

use BackedEnum;
use Filament\Support\Icons\Heroicon;

class Branding extends ManageSettings
{
    protected static array $groups = ['branding'];

    protected static ?string $title = 'Branding';

    protected static ?string $slug = 'settings/branding';

    protected static ?int $navigationSort = 5;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSwatch;
}

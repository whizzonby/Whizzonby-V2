<?php

namespace App\Filament\Pages\Settings;

use BackedEnum;
use Filament\Support\Icons\Heroicon;

class ContactDetails extends ManageSettings
{
    protected static array $groups = ['contact'];

    protected static ?string $title = 'Contact Details';

    protected static ?string $slug = 'settings/contact';

    protected static ?int $navigationSort = 15;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedEnvelope;
}

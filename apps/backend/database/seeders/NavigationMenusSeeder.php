<?php

namespace Database\Seeders;

use App\Modules\Content\Models\NavigationMenu;
use Illuminate\Database\Seeder;

/** Creates the two navigation containers. They start empty. Safe in every environment. */
class NavigationMenusSeeder extends Seeder
{
    public function run(): void
    {
        NavigationMenu::firstOrCreate(['key' => NavigationMenu::HEADER], ['name' => 'Header navigation']);
        NavigationMenu::firstOrCreate(['key' => NavigationMenu::FOOTER], ['name' => 'Footer navigation']);
    }
}

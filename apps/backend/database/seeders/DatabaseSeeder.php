<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Structural data only (roles, permissions, empty navigation menus). Safe in production.
     * Development sample content is in DevelopmentSeeder and refuses to run in production.
     */
    public function run(): void
    {
        $this->call([
            RolesAndPermissionsSeeder::class,
            NavigationMenusSeeder::class,
            // Sprint 4: templates, the readiness checklist (all Missing) and draft compliance statements.
            ProcurementSeeder::class,
            // Sprint 5: email templates and approval policies (four-eyes off). No business records.
            CrmSeeder::class,
            SeoLegacyRedirectSeeder::class,
            InsightsEditorialSeeder::class,
        ]);
    }
}

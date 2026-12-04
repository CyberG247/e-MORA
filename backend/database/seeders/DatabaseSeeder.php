<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            RolesAndPermissionsSeeder::class,
            IncidentCategorySeeder::class,
            LagosSampleGeographySeeder::class,
            SystemSettingsSeeder::class,
            DemoUsersSeeder::class,
        ]);
    }
}

<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class ErpAccessControlSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            PermissionCatalogueSeeder::class,
            RoleTemplateSeeder::class,
            PlatformRoleSeeder::class,
        ]);
    }
}

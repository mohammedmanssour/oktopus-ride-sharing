<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\Users\database\seeders\RolesSeeder;

/**
 * The setup data every environment needs. `app:install` runs it, and tests seed with it.
 */
class InstallSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $this->call([
            RolesSeeder::class,
        ]);
    }
}

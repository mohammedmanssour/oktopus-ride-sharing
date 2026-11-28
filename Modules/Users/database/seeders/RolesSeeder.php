<?php

namespace Modules\Users\database\seeders;

use Illuminate\Database\Seeder;
use Modules\Users\Enums\Role;
use Spatie\Permission\Models\Role as RoleModel;

class RolesSeeder extends Seeder
{
    /**
     * Create the rider, driver and admin roles. Safe to run again.
     */
    public function run(): void
    {
        foreach (Role::cases() as $role) {
            RoleModel::findOrCreate($role->value);
        }
    }
}

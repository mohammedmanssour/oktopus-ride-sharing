<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Modules\Users\Enums\Role;

return new class extends Migration
{
    /**
     * Create one row for each role, so every environment and test database has them.
     */
    public function up(): void
    {
        $now = now();

        DB::table(config('permission.table_names.roles'))->insertOrIgnore(
            array_map(fn (Role $role): array => [
                'name' => $role->value,
                'guard_name' => 'web',
                'created_at' => $now,
                'updated_at' => $now,
            ], Role::cases())
        );
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::table(config('permission.table_names.roles'))
            ->whereIn('name', array_column(Role::cases(), 'value'))
            ->where('guard_name', 'web')
            ->delete();
    }
};

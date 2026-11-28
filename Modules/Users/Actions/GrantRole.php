<?php

namespace Modules\Users\Actions;

use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;
use Modules\Users\Enums\Role;
use Modules\Users\Models\User;
use Spatie\Permission\Guard;
use Spatie\Permission\Models\Role as RoleModel;

/**
 * Grants one role to one user with a single atomic statement.
 *
 * Spatie's assignRole() reads the current roles and then attaches the missing ones,
 * so parallel grants race into a unique-constraint error. One insertOrIgnore keyed on
 * the model_has_roles primary key makes a repeated or racing grant a no-op instead.
 * See docs/adr/0002-spatie-roles-with-atomic-grant.md.
 */
class GrantRole
{
    use AsFake,
        AsObject;

    public function handle(User $user, Role $role): User
    {
        $roleModel = RoleModel::query()
            ->where('name', $role->value)
            ->where('guard_name', Guard::getDefaultName($user))
            ->firstOrFail();

        DB::table(config('permission.table_names.model_has_roles'))->insertOrIgnore([
            'role_id' => $roleModel->getKey(),
            'model_type' => $user->getMorphClass(),
            'model_id' => $user->getKey(),
        ]);

        if ($user->relationLoaded('roles') && ! $user->roles->contains($roleModel)) {
            $user->roles->push($roleModel);
        }

        return $user;
    }
}

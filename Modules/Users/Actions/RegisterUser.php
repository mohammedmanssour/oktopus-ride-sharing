<?php

namespace Modules\Users\Actions;

use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;
use Modules\Users\Data\UserData;
use Modules\Users\Enums\Role;
use Modules\Users\Models\User;

class RegisterUser
{
    use AsFake,
        AsObject;

    public function handle(UserData $data): User
    {
        return DB::transaction(function () use ($data): User {
            $user = User::create($data->toArray());

            return GrantRole::make()->handle($user, Role::Rider);
        });
    }
}

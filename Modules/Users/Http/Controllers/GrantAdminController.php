<?php

namespace Modules\Users\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\Users\Actions\GrantRole;
use Modules\Users\Enums\Channel;
use Modules\Users\Enums\Role;
use Modules\Users\Models\User;

/**
 * An admin makes another user an admin. Granting to an existing admin is a no-op.
 */
class GrantAdminController extends Controller
{
    public function __invoke(Request $request, User $user): JsonResponse
    {
        return fractal()
            ->item(GrantRole::make()->handle($user, Role::Admin))
            ->transformWith(User::trnasformer())
            ->parseIncludesWhen($request->credential()?->isChannel(Channel::AdminPanel), 'roles')
            ->respond();
    }
}

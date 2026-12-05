<?php

namespace Modules\Users\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Modules\Users\Actions\AttemptLoginWithRole;
use Modules\Users\Enums\Channel;
use Modules\Users\Enums\Role;
use Modules\Users\Events\UserLoggedIn;
use Modules\Users\Http\Requests\LoginRequest;
use Modules\Users\Models\User;

/**
 * The admin panel's login. Same shape as the user login; it issues an admin-panel credential.
 */
class AdminLoginController extends Controller
{
    public function __invoke(LoginRequest $request): JsonResponse
    {
        $token = AttemptLoginWithRole::make()->handle($request->toDTO(Role::Admin), Channel::AdminPanel);

        event(new UserLoggedIn(Auth::user(), Channel::AdminPanel));

        return fractal()
            ->item(Auth::user())
            ->transformWith(User::trnasformer())
            ->parseIncludes('roles')
            ->addMeta([
                'token' => $token?->plainTextToken,
            ])
            ->respond();
    }
}

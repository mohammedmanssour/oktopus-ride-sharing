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
 * The driver app's login. Same shape as the user login; it issues a driver-app credential.
 */
class DriverLoginController extends Controller
{
    public function __invoke(LoginRequest $request): JsonResponse
    {
        $token = AttemptLoginWithRole::make()->handle($request->toDTO(Role::Driver), Channel::DriverApp);

        event(new UserLoggedIn(Auth::user(), Channel::DriverApp));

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

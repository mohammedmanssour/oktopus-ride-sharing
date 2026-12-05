<?php

namespace Modules\Users\Http\Controllers;

use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Modules\Users\Actions\AttemptLoginWithRole;
use Modules\Users\Enums\Channel;
use Modules\Users\Enums\Role;
use Modules\Users\Events\UserLoggedIn;
use Modules\Users\Http\Requests\LoginRequest;
use Modules\Users\Models\User;

class LoginController extends Controller
{
    public function __invoke(LoginRequest $request)
    {
        $token = AttemptLoginWithRole::make()->handle($request->toDTO(Role::Rider), Channel::UserApp);

        event(new UserLoggedIn(Auth::user(), Channel::UserApp));

        return fractal()
            ->item(Auth::user())
            ->transformWith(User::trnasformer())
            ->parseIncludesWhen($request->credential()?->isChannel(Channel::AdminPanel), 'roles')
            ->addMeta([
                'token' => $token?->plainTextToken,
            ])
            ->respond();
    }
}

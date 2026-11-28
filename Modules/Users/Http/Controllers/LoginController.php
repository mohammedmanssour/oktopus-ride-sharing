<?php

namespace Modules\Users\Http\Controllers;

use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Modules\Users\Actions\AttemptLogin;
use Modules\Users\Enums\Channel;
use Modules\Users\Events\UserLoggedIn;
use Modules\Users\Http\Requests\LoginRequest;
use Modules\Users\Models\User;

class LoginController extends Controller
{
    public function __invoke(LoginRequest $request)
    {
        $token = AttemptLogin::make()->handle($request->toDTO());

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

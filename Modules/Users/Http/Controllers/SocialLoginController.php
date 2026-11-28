<?php

namespace Modules\Users\Http\Controllers;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Laravel\Socialite\Facades\Socialite;
use Modules\Users\Actions\RegisterSocialUser;

class SocialLoginController extends Controller
{
    const SUPPORTED_PROVIDERS = ['google'];

    public function __construct()
    {
        $this->middleware(function (Request $request, Closure $next) {
            $this->validate($request);

            return $next($request);
        });
    }

    public function show(Request $request)
    {
        $response = Socialite::driver($request->provider)->stateless()->redirect();

        return response()->json([
            'data' => [
                'redirect_to' => $response->getTargetUrl(),
            ],
        ]);
    }

    public function store(Request $request)
    {
        $user = Socialite::driver($request->provider)->stateless()->user();

        $model = RegisterSocialUser::make()->handle($user, $request->provider);

        Auth::login($model);

        return redirect(config('users.dashboard_url'));
    }

    public function validate(Request $request)
    {
        abort_if(
            ! in_array($request->provider, self::SUPPORTED_PROVIDERS),
            Response::HTTP_BAD_REQUEST,
            'Provider not suppported!'
        );
    }
}

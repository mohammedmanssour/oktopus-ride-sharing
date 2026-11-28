<?php

namespace Modules\Users\Http\Controllers;

use Illuminate\Auth\Events\Registered;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use Modules\Users\Actions\RegisterUser;
use Modules\Users\Http\Requests\RegistrationRequest;

class RegistrationController extends Controller
{
    public function __invoke(RegistrationRequest $request): JsonResponse
    {
        $user = RegisterUser::make()->handle($request->toDTO());
        event(new Registered($user));

        return response()->json(status: 201);
    }
}

<?php

namespace Modules\Users\Http\Controllers;

use Illuminate\Auth\Events\Registered;
use Illuminate\Routing\Controller;
use Modules\Users\Http\Requests\RegistrationRequest;
use Modules\Users\Models\User;

class RegistrationController extends Controller
{
    public function __invoke(RegistrationRequest $request)
    {
        $user = User::create($request->toDTO()->toArray());
        event(new Registered($user));

        return response()->json(status: 201);
    }
}

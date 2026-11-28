<?php

namespace Modules\Users\Http\Controllers;

use Illuminate\Routing\Controller;
use Modules\Users\Actions\ForgotPassword;
use Modules\Users\Actions\ResetPassword;
use Modules\Users\Http\Requests\Password\ForgotPasswordRequest;
use Modules\Users\Http\Requests\Password\ResetPasswordRequest;

class PasswordController extends Controller
{
    public function store(ForgotPasswordRequest $request)
    {
        ForgotPassword::make()->handle($request->toDTO());

        return response()->json(null, 204);
    }

    public function update(ResetPasswordRequest $request)
    {
        $user = ResetPassword::make()->handle($request->toDTO());

        return response()->json(null, 204);
    }
}

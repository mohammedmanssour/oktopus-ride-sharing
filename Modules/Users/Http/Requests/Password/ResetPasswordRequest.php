<?php

namespace Modules\Users\Http\Requests\Password;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;
use Modules\Users\Data\ResetPasswordData;

class ResetPasswordRequest extends FormRequest
{
    public function rules()
    {
        return [
            'token' => ['required'],
            'email' => ['required', 'email'],
            'password' => ['required', Password::defaults(), 'confirmed'],
        ];
    }

    public function toDTO(): ResetPasswordData
    {
        return ResetPasswordData::fromRequest($this);
    }
}

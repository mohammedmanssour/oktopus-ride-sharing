<?php

namespace Modules\Users\Http\Requests\Password;

use Illuminate\Foundation\Http\FormRequest;
use Modules\Users\Data\ForgotPasswordData;

class ForgotPasswordRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     */
    public function rules(): array
    {
        return [
            'email' => ['required', 'email'],
        ];
    }

    public function toDTO(): ForgotPasswordData
    {
        return ForgotPasswordData::fromRequest($this);
    }
}

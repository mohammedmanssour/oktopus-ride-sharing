<?php

namespace Modules\Users\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\Validator;
use Modules\Shared\Concerns\EnableSometimes;
use Modules\Users\Data\UserData;

class UpdateUserRequest extends FormRequest
{
    use EnableSometimes;

    /**
     * Get the validation rules that apply to the request.
     */
    public function rules(): array
    {
        return [
            'name' => $this->withSometimes(['required', 'string']),
            'email' => $this->withSometimes(
                [
                    'required',
                    'string',
                    'email',
                    Rule::unique('users', 'email')->ignore($this->user()->id),
                ]
            ),
            'current_password' => ['current_password'],
            'password' => ['confirmed', Password::defaults()],
            'timezone' => $this->withSometimes(['required', 'timezone']),
            'bio' => $this->withSometimes(['required', 'string', 'max:1000']),
            'profile_picture' => $this->withSometimes(['required', 'file', 'image', 'max:5120']),
        ];
    }

    public function withValidator(Validator $validator)
    {
        $validator->sometimes('password', 'required', fn ($input) => $this->has('current_password'));
        $validator->sometimes('current_password', 'required', fn ($input) => $this->has('password'));
    }

    public function toDTO(): UserData
    {
        return UserData::fromRequest($this);
    }
}

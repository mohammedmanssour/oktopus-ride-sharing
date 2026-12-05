<?php

namespace Modules\Users\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;
use Modules\Users\Data\LoginData;
use Modules\Users\Enums\Role;

class LoginRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     */
    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'email'],
            'password' => ['required', Password::defaults()],
            'remember_me' => ['nullable', 'boolean'],
        ];
    }

    /**
     * @param  Role  $role  the role the login channel admits, set by the controller
     */
    public function toDTO(Role $role): LoginData
    {
        $data = LoginData::fromRequest($this);
        $data->fromFrontend = $this->fromFrontend();
        $data->ip = $this->ip();
        $data->role = $role;

        return $data;
    }
}

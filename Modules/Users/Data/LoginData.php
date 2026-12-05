<?php

namespace Modules\Users\Data;

use Modules\Users\Enums\Role;
use MohammedManssour\DTO\Concerns\AsDTO;

class LoginData
{
    use AsDTO;

    public string $email;

    public string $password;

    public bool $remember_me = true;

    public string $ip;

    public bool $fromFrontend = false;

    /**
     * The role the login channel admits. The controller sets it; it never comes from the request body.
     */
    public Role $role;
}

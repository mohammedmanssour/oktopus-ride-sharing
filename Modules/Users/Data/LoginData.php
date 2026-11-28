<?php

namespace Modules\Users\Data;

use MohammedManssour\DTO\Concerns\AsDTO;

class LoginData
{
    use AsDTO;

    public string $email;

    public string $password;

    public bool $remember_me = true;

    public string $ip;

    public bool $fromFrontend = false;
}

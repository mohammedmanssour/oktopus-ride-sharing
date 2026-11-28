<?php

namespace Modules\Users\Data;

use MohammedManssour\DTO\Concerns\AsDTO;

class ResetPasswordData
{
    use AsDTO;

    public string $token;

    public string $email;

    public string $password;
}

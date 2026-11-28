<?php

namespace Modules\Users\Data;

use Modules\Users\Models\User;
use MohammedManssour\DTO\Concerns\AsDTO;

class ForgotPasswordData
{
    use AsDTO;

    public string $email;

    public User $user;
}

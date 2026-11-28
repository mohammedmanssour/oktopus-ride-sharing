<?php

namespace Modules\Users\Data;

use Illuminate\Http\UploadedFile;
use MohammedManssour\DTO\Concerns\AsDTO;

class UserData
{
    use AsDTO;

    public string $name;

    public string $email;

    public string $password;

    public string $timezone;

    public ?string $bio;

    public ?UploadedFile $profile_picture;

    public function setProfilePicture($value)
    {
        $this->profile_picture = $value;
    }
}

<?php

namespace Modules\Users\Tests\Unit\Actions;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Users\Actions\RegisterUser;
use Modules\Users\Data\UserData;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class RegisterUserTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function a_registered_user_is_a_rider_only(): void
    {
        $user = RegisterUser::make()->handle(UserData::fromArray([
            'name' => 'Jane Rider',
            'email' => 'jane@example.com',
            'password' => 'secret123',
            'timezone' => 'Asia/Dubai',
        ]));

        $this->assertSame(['rider'], $user->getRoleNames()->all());
        $this->assertSame('jane@example.com', $user->email);
    }
}

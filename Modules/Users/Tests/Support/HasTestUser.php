<?php

namespace Modules\Users\Tests\Support;

use Laravel\Sanctum\Sanctum;
use Modules\Users\Models\User;

trait HasTestUser
{
    public function user(): User
    {
        return once(function () {
            /** @var User */
            $user = User::factory()->create([
                'timezone' => 'Asia/Dubai',
            ]);

            Sanctum::actingAs($user);

            return $user;
        });
    }
}

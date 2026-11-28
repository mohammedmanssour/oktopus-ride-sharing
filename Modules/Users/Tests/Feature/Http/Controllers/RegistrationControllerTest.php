<?php

namespace Modules\Users\Tests\Feature\Http\Controllers;

use Arr;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class RegistrationControllerTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function it_registers_user()
    {
        $data = [
            'name' => fake()->name(),
            'email' => fake()->email(),
            'password' => 'secret123',
            'password_confirmation' => 'secret123',
            'timezone' => fake()->timezone(),
        ];

        $this->post(route('register'), $data)
            ->assertCreated();

        $this->assertDatabaseHas('users', Arr::except($data, ['password', 'password_confirmation']));
    }
}

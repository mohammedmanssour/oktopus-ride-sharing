<?php

namespace Modules\Users\Tests\Unit\Actions;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Socialite\Two\User as SocialUser;
use Modules\Users\Actions\GrantRole;
use Modules\Users\Actions\RegisterSocialUser;
use Modules\Users\Enums\Role;
use Modules\Users\Models\User;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class RegisterSocialUserTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function a_new_google_user_is_a_rider(): void
    {
        $user = RegisterSocialUser::make()->handle($this->googleUser('google-123', 'new@example.com'), 'google');

        $this->assertSame(['rider'], $user->getRoleNames()->all());
    }

    #[Test]
    public function an_existing_user_signing_in_with_google_gains_no_duplicate_role(): void
    {
        $existing = User::factory()->create(['email' => 'rider@example.com', 'google_id' => 'google-456']);
        GrantRole::make()->handle($existing, Role::Rider);

        $user = RegisterSocialUser::make()->handle($this->googleUser('google-456', 'rider@example.com'), 'google');

        $this->assertTrue($user->is($existing));
        $this->assertSame(['rider'], $user->getRoleNames()->all());
        $this->assertDatabaseCount('model_has_roles', 1);
    }

    #[Test]
    public function an_existing_user_without_rider_becomes_a_rider_and_keeps_other_roles(): void
    {
        $existing = User::factory()->create(['email' => 'driver@example.com']);
        GrantRole::make()->handle($existing, Role::Driver);

        $user = RegisterSocialUser::make()->handle($this->googleUser('google-789', 'driver@example.com'), 'google');

        $this->assertTrue($user->is($existing));
        $this->assertEqualsCanonicalizing(['driver', 'rider'], $user->getRoleNames()->all());
    }

    private function googleUser(string $id, string $email): SocialUser
    {
        return (new SocialUser)->map(['id' => $id, 'email' => $email, 'name' => 'Sam Google']);
    }
}

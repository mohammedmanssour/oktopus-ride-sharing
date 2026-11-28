<?php

namespace Modules\Cities\Tests\Feature\Http\Controllers;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Cities\Models\City;
use Modules\Cities\Models\Tariff;
use Modules\Users\Actions\GrantRole;
use Modules\Users\Enums\Channel;
use Modules\Users\Enums\Role;
use Modules\Users\Models\User;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class CitiesControllerTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function an_admin_on_the_admin_panel_creates_a_city_with_its_first_tariff(): void
    {
        $response = $this->withToken($this->tokenFor($this->userWithRole(Role::Admin), Channel::AdminPanel))
            ->postJson(route('admin.cities.store'), $this->dubai())
            ->assertCreated();

        $city = City::query()->sole();
        $tariff = Tariff::query()->sole();
        $this->assertSame($tariff->id, $city->current_tariff_id);

        $response
            ->assertJsonPath('data.id', $city->id)
            ->assertJsonPath('data.name', 'Dubai')
            ->assertJsonPath('data.current_tariff.data.id', $tariff->id)
            ->assertJsonPath('data.current_tariff.data.currency', 'AED')
            ->assertJsonPath('data.current_tariff.data.base_fare', [
                'raw' => '500',
                'decimal' => 5,
                'currency' => 'AED',
                'formatted' => "AED\u{00A0}5.00",
            ])
            ->assertJsonPath('data.current_tariff.data.per_km_fare.raw', '200')
            ->assertJsonPath('data.current_tariff.data.per_minute_fare.raw', '50')
            ->assertJsonPath('data.current_tariff.data.minimum_fare.raw', '1500')
            ->assertJsonPath('data.current_tariff.data.platform_fee', 12.5);
    }

    #[Test]
    public function an_invalid_payload_is_unprocessable(): void
    {
        $this->withToken($this->tokenFor($this->userWithRole(Role::Admin), Channel::AdminPanel))
            ->postJson(route('admin.cities.store'), [...$this->dubai(), 'platform_fee' => 120])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['platform_fee']);

        $this->assertSame(0, City::query()->count());
    }

    #[Test]
    public function a_rider_on_the_admin_panel_is_forbidden(): void
    {
        $this->withToken($this->tokenFor($this->userWithRole(Role::Rider), Channel::AdminPanel))
            ->postJson(route('admin.cities.store'), $this->dubai())
            ->assertForbidden();

        $this->assertSame(0, City::query()->count());
    }

    #[Test]
    public function an_admin_with_a_user_app_token_is_forbidden(): void
    {
        $this->withToken($this->tokenFor($this->userWithRole(Role::Admin), Channel::UserApp))
            ->postJson(route('admin.cities.store'), $this->dubai())
            ->assertForbidden();

        $this->assertSame(0, City::query()->count());
    }

    #[Test]
    public function a_request_without_a_credential_is_unauthenticated(): void
    {
        $this->postJson(route('admin.cities.store'), $this->dubai())
            ->assertUnauthorized();

        $this->assertSame(0, City::query()->count());
    }

    /**
     * @return array<string, mixed>
     */
    private function dubai(): array
    {
        return [
            'name' => 'Dubai',
            'currency' => 'AED',
            'base_fare' => 500,
            'per_km_fare' => 200,
            'per_minute_fare' => 50,
            'minimum_fare' => 1500,
            'platform_fee' => 12.5,
        ];
    }

    private function userWithRole(Role $role): User
    {
        return GrantRole::make()->handle(User::factory()->create(), $role);
    }

    private function tokenFor(User $user, Channel $channel): string
    {
        return $user->createToken('app', [$channel->value])->plainTextToken;
    }
}

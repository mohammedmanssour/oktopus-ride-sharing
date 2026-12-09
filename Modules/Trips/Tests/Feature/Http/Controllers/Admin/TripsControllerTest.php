<?php

namespace Modules\Trips\Tests\Feature\Http\Controllers\Admin;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\Billing\Models\Payment;
use Modules\Billing\Models\Refund;
use Modules\Shared\Support\Money;
use Modules\Trips\Models\Trip;
use Modules\Users\Enums\Channel;
use Modules\Users\Enums\Role;
use Modules\Users\Tests\Support\CreatesUsersWithRoles;
use Modules\Users\Tests\Support\StartsNextRequest;
use Money\Currency;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class TripsControllerTest extends TestCase
{
    use CreatesUsersWithRoles,
        RefreshDatabase,
        StartsNextRequest;

    #[Test]
    public function an_admin_views_a_trip_with_each_payment_and_the_refunds_of_each_payment(): void
    {
        $trip = Trip::factory()->completed()->create();
        $currency = new Currency($trip->currency);
        $failed = Payment::factory()->for($trip)->failed()->create(['amount' => Money::fromInt(2000, $currency)]);
        $succeeded = Payment::factory()->for($trip)->succeeded()->create(['amount' => Money::fromInt(2000, $currency)]);
        $first = Refund::factory()->for($succeeded)->create(['amount' => Money::fromInt(500, $currency)]);
        $second = Refund::factory()->for($succeeded)->create(['amount' => Money::fromInt(300, $currency), 'provider_reference_id' => null]);

        $response = $this->withToken($this->tokenFor($this->userWithRole(Role::Admin), Channel::AdminPanel))
            ->getJson(route('admin.trips.show', $trip))
            ->assertOk()
            ->assertJsonPath('data.id', $trip->id)
            ->assertJsonPath('data.status', 'completed')
            ->assertJsonPath('data.final_fare.raw', $trip->final_fare->getAmount())
            ->assertJsonCount(2, 'data.payments.data')
            ->assertJsonPath('data.payments.data.0.id', $failed->id)
            ->assertJsonPath('data.payments.data.0.status', 'failed')
            ->assertJsonPath('data.payments.data.0.refunds.data', [])
            ->assertJsonPath('data.payments.data.1.id', $succeeded->id)
            ->assertJsonPath('data.payments.data.1.status', 'succeeded')
            ->assertJsonCount(2, 'data.payments.data.1.refunds.data')
            ->assertJsonPath('data.payments.data.1.refunds.data.0.id', $first->id)
            ->assertJsonPath('data.payments.data.1.refunds.data.0.amount.raw', '500')
            ->assertJsonPath('data.payments.data.1.refunds.data.0.is_confirmed', true)
            ->assertJsonPath('data.payments.data.1.refunds.data.1.id', $second->id)
            ->assertJsonPath('data.payments.data.1.refunds.data.1.amount.raw', '300')
            ->assertJsonPath('data.payments.data.1.refunds.data.1.is_confirmed', false);

        $this->assertStringNotContainsString($succeeded->provider_reference_id, $response->getContent());
        $this->assertStringNotContainsString($first->provider_reference_id, $response->getContent());
    }

    #[Test]
    #[TestWith(['requested'])]
    #[TestWith(['matched'])]
    #[TestWith(['cancelled'])]
    public function an_admin_views_a_trip_at_any_status_with_no_payments(string $state): void
    {
        $trip = Trip::factory()->{$state}()->create();

        $this->withToken($this->tokenFor($this->userWithRole(Role::Admin), Channel::AdminPanel))
            ->getJson(route('admin.trips.show', $trip))
            ->assertOk()
            ->assertJsonPath('data.id', $trip->id)
            ->assertJsonPath('data.payments.data', []);
    }

    #[Test]
    public function the_view_runs_the_same_number_of_queries_for_one_payment_and_for_four(): void
    {
        $admin = $this->userWithRole(Role::Admin);
        $trip = Trip::factory()->completed()->create();
        Refund::factory()->for(Payment::factory()->for($trip)->succeeded())->create();

        $queriesForOnePayment = $this->countQueries(fn () => $this->withToken($this->tokenFor($admin, Channel::AdminPanel))->getJson(route('admin.trips.show', $trip))->assertJsonCount(1, 'data.payments.data'));

        Refund::factory()->count(3)->sequence(fn (): array => ['payment_id' => Payment::factory()->for($trip)->succeeded()])->create();

        $queriesForFourPayments = $this->countQueries(fn () => $this->withToken($this->tokenFor($admin, Channel::AdminPanel))->getJson(route('admin.trips.show', $trip))->assertJsonCount(4, 'data.payments.data'));

        $this->assertSame($queriesForOnePayment, $queriesForFourPayments);
    }

    #[Test]
    public function a_missing_trip_gets_404(): void
    {
        $this->withToken($this->tokenFor($this->userWithRole(Role::Admin), Channel::AdminPanel))
            ->getJson(route('admin.trips.show', 999999))
            ->assertNotFound();
    }

    #[Test]
    public function a_guest_is_unauthenticated(): void
    {
        $this->getJson(route('admin.trips.show', Trip::factory()->create()))->assertUnauthorized();
    }

    #[Test]
    public function a_rider_on_the_admin_panel_is_forbidden(): void
    {
        $trip = Trip::factory()->create();

        $this->withToken($this->tokenFor($trip->rider, Channel::AdminPanel))
            ->getJson(route('admin.trips.show', $trip))
            ->assertForbidden();
    }

    #[Test]
    public function an_admin_with_a_user_app_token_is_forbidden(): void
    {
        $this->withToken($this->tokenFor($this->userWithRole(Role::Admin), Channel::UserApp))
            ->getJson(route('admin.trips.show', Trip::factory()->create()))
            ->assertForbidden();
    }

    private function countQueries(callable $callback): int
    {
        $this->startNextRequest();
        DB::flushQueryLog();
        DB::enableQueryLog();
        $callback();
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    }
}

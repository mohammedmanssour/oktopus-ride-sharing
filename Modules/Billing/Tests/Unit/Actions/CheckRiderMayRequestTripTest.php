<?php

namespace Modules\Billing\Tests\Unit\Actions;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Billing\Actions\CheckRiderMayRequestTrip;
use Modules\Billing\Models\BillingProfile;
use Modules\Billing\Models\LedgerEntry;
use Modules\Billing\Models\PaymentMethod;
use Modules\Trips\Exceptions\PaymentMethodRequiredException;
use Modules\Trips\Exceptions\UnpaidTripException;
use Modules\Trips\Models\Trip;
use Modules\Users\Models\User;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class CheckRiderMayRequestTripTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function a_rider_with_no_billing_profile_may_not_request_a_trip(): void
    {
        $this->expectException(PaymentMethodRequiredException::class);

        CheckRiderMayRequestTrip::make()->handle(User::factory()->create());
    }

    #[Test]
    public function a_rider_whose_profile_has_no_default_may_not_request_a_trip(): void
    {
        $profile = BillingProfile::factory()->create();

        $this->expectException(PaymentMethodRequiredException::class);

        CheckRiderMayRequestTrip::make()->handle($profile->user);
    }

    #[Test]
    public function a_rider_who_removed_every_card_but_the_default_may_request_a_trip(): void
    {
        $profile = BillingProfile::factory()->withDefaultPaymentMethod()->create();
        PaymentMethod::factory()->for($profile)->create()->delete();

        $this->assertTrue(CheckRiderMayRequestTrip::make()->handle($profile->user));
    }

    #[Test]
    public function another_riders_default_does_not_count(): void
    {
        BillingProfile::factory()->withDefaultPaymentMethod()->create();

        $this->expectException(PaymentMethodRequiredException::class);

        CheckRiderMayRequestTrip::make()->handle(User::factory()->create());
    }

    /**
     * An unpaid trip: a failed payment, or a pending payment, because the app does not know if the money moved.
     */
    #[Test]
    #[TestWith(['failed'])]
    #[TestWith(['pending'])]
    public function a_rider_whose_trip_has_no_succeeded_payment_may_not_request_a_trip(string $status): void
    {
        $profile = BillingProfile::factory()->withDefaultPaymentMethod()->create();
        LedgerEntry::factory()->for($profile)->create(['status' => $status]);

        $this->expectException(UnpaidTripException::class);

        CheckRiderMayRequestTrip::make()->handle($profile->user);
    }

    #[Test]
    public function a_rider_whose_trips_are_all_paid_may_request_a_trip(): void
    {
        $profile = BillingProfile::factory()->withDefaultPaymentMethod()->create();
        LedgerEntry::factory()->for($profile)->succeeded()->count(2)->create();

        $this->assertTrue(CheckRiderMayRequestTrip::make()->handle($profile->user));
    }

    /**
     * The first payment of the trip failed and a later one succeeded: the trip is paid.
     */
    #[Test]
    public function a_trip_with_a_failed_payment_and_a_succeeded_payment_is_paid(): void
    {
        $profile = BillingProfile::factory()->withDefaultPaymentMethod()->create();
        $trip = Trip::factory()->for($profile->user, 'rider')->completed()->create();
        LedgerEntry::factory()->for($profile)->failed()->create(['trip_id' => $trip->id]);
        LedgerEntry::factory()->for($profile)->succeeded()->create(['trip_id' => $trip->id]);

        $this->assertTrue(CheckRiderMayRequestTrip::make()->handle($profile->user));
    }

    #[Test]
    public function one_unpaid_trip_among_paid_trips_stops_the_rider(): void
    {
        $profile = BillingProfile::factory()->withDefaultPaymentMethod()->create();
        LedgerEntry::factory()->for($profile)->succeeded()->create();
        LedgerEntry::factory()->for($profile)->failed()->create();

        $this->expectException(UnpaidTripException::class);

        CheckRiderMayRequestTrip::make()->handle($profile->user);
    }

    #[Test]
    public function another_riders_unpaid_trip_does_not_count(): void
    {
        $profile = BillingProfile::factory()->withDefaultPaymentMethod()->create();
        LedgerEntry::factory()->failed()->create();

        $this->assertTrue(CheckRiderMayRequestTrip::make()->handle($profile->user));
    }

    /**
     * The rider's last card was detached at the provider during the trip, so the payment failed.
     */
    #[Test]
    public function the_unpaid_trip_is_the_reason_before_the_missing_payment_method(): void
    {
        $profile = BillingProfile::factory()->create();
        LedgerEntry::factory()->for($profile)->failed('no_payment_method')->create(['payment_method_id' => null]);

        $this->expectException(UnpaidTripException::class);

        CheckRiderMayRequestTrip::make()->handle($profile->user);
    }
}

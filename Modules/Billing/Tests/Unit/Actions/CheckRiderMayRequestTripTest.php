<?php

namespace Modules\Billing\Tests\Unit\Actions;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Billing\Actions\CheckRiderMayRequestTrip;
use Modules\Billing\Exceptions\PaymentMethodRequiredException;
use Modules\Billing\Exceptions\UnpaidTripException;
use Modules\Billing\Models\BillingProfile;
use Modules\Billing\Models\PaymentMethod;
use Modules\Trips\Models\Trip;
use Modules\Users\Models\User;
use PHPUnit\Framework\Attributes\DoesNotPerformAssertions;
use PHPUnit\Framework\Attributes\Test;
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
    #[DoesNotPerformAssertions]
    public function a_rider_who_removed_every_card_but_the_default_may_request_a_trip(): void
    {
        $profile = BillingProfile::factory()->withDefaultPaymentMethod()->create();
        PaymentMethod::factory()->for($profile)->create()->delete();

        CheckRiderMayRequestTrip::make()->handle($profile->user);
    }

    #[Test]
    public function another_riders_default_does_not_count(): void
    {
        BillingProfile::factory()->withDefaultPaymentMethod()->create();

        $this->expectException(PaymentMethodRequiredException::class);

        CheckRiderMayRequestTrip::make()->handle(User::factory()->create());
    }

    #[Test]
    public function a_rider_with_an_unpaid_trip_may_not_request_a_trip(): void
    {
        $rider = BillingProfile::factory()->withDefaultPaymentMethod()->create()->user;
        Trip::factory()->for($rider, 'rider')->completed()->create();

        $this->expectException(UnpaidTripException::class);

        CheckRiderMayRequestTrip::make()->handle($rider);
    }

    #[Test]
    #[DoesNotPerformAssertions]
    public function a_rider_whose_completed_trip_is_paid_may_request_a_trip(): void
    {
        $rider = BillingProfile::factory()->withDefaultPaymentMethod()->create()->user;
        Trip::factory()->for($rider, 'rider')->paid()->create();

        CheckRiderMayRequestTrip::make()->handle($rider);
    }

    /**
     * The missing payment method is the first thing the rider must fix.
     */
    #[Test]
    public function a_rider_with_no_default_and_an_unpaid_trip_reads_about_the_payment_method_first(): void
    {
        $rider = User::factory()->create();
        Trip::factory()->for($rider, 'rider')->completed()->create();

        $this->expectException(PaymentMethodRequiredException::class);

        CheckRiderMayRequestTrip::make()->handle($rider);
    }
}

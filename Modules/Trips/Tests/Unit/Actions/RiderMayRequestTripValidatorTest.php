<?php

namespace Modules\Trips\Tests\Unit\Actions;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Billing\Exceptions\PaymentMethodRequiredException;
use Modules\Billing\Exceptions\UnpaidTripException;
use Modules\Billing\Models\BillingProfile;
use Modules\Billing\Models\PaymentMethod;
use Modules\Trips\Actions\RiderMayRequestTripValidator;
use Modules\Trips\Exceptions\OpenTripAsDriverException;
use Modules\Trips\Exceptions\OpenTripExistsException;
use Modules\Trips\Models\Trip;
use Modules\Users\Models\User;
use PHPUnit\Framework\Attributes\DoesNotPerformAssertions;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class RiderMayRequestTripValidatorTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function a_rider_with_no_billing_profile_may_not_request_a_trip(): void
    {
        $this->expectException(PaymentMethodRequiredException::class);

        RiderMayRequestTripValidator::make()->handle(User::factory()->create());
    }

    #[Test]
    public function a_rider_whose_profile_has_no_default_may_not_request_a_trip(): void
    {
        $profile = BillingProfile::factory()->create();

        $this->expectException(PaymentMethodRequiredException::class);

        RiderMayRequestTripValidator::make()->handle($profile->user);
    }

    #[Test]
    #[DoesNotPerformAssertions]
    public function a_rider_who_removed_every_card_but_the_default_may_request_a_trip(): void
    {
        $profile = BillingProfile::factory()->withDefaultPaymentMethod()->create();
        PaymentMethod::factory()->for($profile)->create()->delete();

        RiderMayRequestTripValidator::make()->handle($profile->user);
    }

    #[Test]
    public function another_riders_default_does_not_count(): void
    {
        BillingProfile::factory()->withDefaultPaymentMethod()->create();

        $this->expectException(PaymentMethodRequiredException::class);

        RiderMayRequestTripValidator::make()->handle(User::factory()->create());
    }

    #[Test]
    public function a_rider_with_an_unpaid_trip_may_not_request_a_trip(): void
    {
        $rider = BillingProfile::factory()->withDefaultPaymentMethod()->create()->user;
        Trip::factory()->for($rider, 'rider')->completed()->create();

        $this->expectException(UnpaidTripException::class);

        RiderMayRequestTripValidator::make()->handle($rider);
    }

    #[Test]
    #[DoesNotPerformAssertions]
    public function a_rider_whose_completed_trip_is_paid_may_request_a_trip(): void
    {
        $rider = BillingProfile::factory()->withDefaultPaymentMethod()->create()->user;
        Trip::factory()->for($rider, 'rider')->paid()->create();

        RiderMayRequestTripValidator::make()->handle($rider);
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

        RiderMayRequestTripValidator::make()->handle($rider);
    }

    #[Test]
    public function a_rider_with_an_open_trip_may_not_request_a_trip(): void
    {
        $rider = BillingProfile::factory()->withDefaultPaymentMethod()->create()->user;
        Trip::factory()->for($rider, 'rider')->matched()->create();

        $this->expectException(OpenTripExistsException::class);

        RiderMayRequestTripValidator::make()->handle($rider);
    }

    #[Test]
    public function the_driver_of_an_open_trip_may_not_request_a_trip(): void
    {
        $user = BillingProfile::factory()->withDefaultPaymentMethod()->create()->user;
        Trip::factory()->matched()->create(['driver_id' => $user->id]);

        $this->expectException(OpenTripAsDriverException::class);

        RiderMayRequestTripValidator::make()->handle($user);
    }

    /**
     * The open trip is the first reason the rider reads.
     */
    #[Test]
    public function a_rider_with_an_open_trip_and_no_default_reads_about_the_open_trip_first(): void
    {
        $rider = User::factory()->create();
        Trip::factory()->for($rider, 'rider')->requested()->create();

        $this->expectException(OpenTripExistsException::class);

        RiderMayRequestTripValidator::make()->handle($rider);
    }
}

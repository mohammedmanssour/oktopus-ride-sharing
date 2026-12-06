<?php

namespace Modules\Billing\Tests\Unit\Actions;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Billing\Actions\CheckRiderMayRequestTrip;
use Modules\Billing\Models\BillingProfile;
use Modules\Billing\Models\PaymentMethod;
use Modules\Users\Models\User;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class CheckRiderMayRequestTripTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function a_rider_with_no_billing_profile_may_not_request_a_trip(): void
    {
        $this->assertFalse(CheckRiderMayRequestTrip::make()->handle(User::factory()->create()));
    }

    #[Test]
    public function a_rider_whose_profile_has_no_default_may_not_request_a_trip(): void
    {
        $profile = BillingProfile::factory()->create();

        $this->assertFalse(CheckRiderMayRequestTrip::make()->handle($profile->user));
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

        $this->assertFalse(CheckRiderMayRequestTrip::make()->handle(User::factory()->create()));
    }
}

<?php

namespace Modules\Billing\Tests\Unit\Http\Requests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Billing\Http\Requests\StoreTripPaymentRequest;
use Modules\Billing\Models\PaymentMethod;
use Modules\Billing\Tests\Support\CreatesRidersWithPaymentMethods;
use Modules\Users\Models\User;
use MohammedManssour\FormRequestTester\TestsFormRequests;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class StoreTripPaymentRequestTest extends TestCase
{
    use CreatesRidersWithPaymentMethods,
        RefreshDatabase,
        TestsFormRequests;

    #[Test]
    public function a_payment_method_of_the_rider_passes_validation(): void
    {
        $rider = $this->riderWithPaymentMethod();
        $this->actingAs($rider);

        $this->formRequest(StoreTripPaymentRequest::class)
            ->post(['payment_method_id' => $rider->billingProfile->default_payment_method_id])
            ->assertAuthorized()
            ->assertValidationPassed();
    }

    #[Test]
    #[TestWith([[]], 'missing')]
    #[TestWith([['payment_method_id' => 'card']], 'not an integer')]
    #[TestWith([['payment_method_id' => 999999]], 'unknown')]
    public function an_invalid_payment_method_fails_validation(array $payload): void
    {
        $this->actingAs($this->riderWithPaymentMethod());

        $this->formRequest(StoreTripPaymentRequest::class)
            ->post($payload)
            ->assertValidationFailed()
            ->assertValidationErrors(['payment_method_id']);
    }

    #[Test]
    public function a_payment_method_of_another_rider_fails_validation(): void
    {
        $this->actingAs($this->riderWithPaymentMethod());
        $other = $this->riderWithPaymentMethod();

        $this->formRequest(StoreTripPaymentRequest::class)
            ->post(['payment_method_id' => $other->billingProfile->default_payment_method_id])
            ->assertValidationFailed()
            ->assertValidationErrors(['payment_method_id']);
    }

    #[Test]
    public function a_removed_payment_method_fails_validation(): void
    {
        $rider = $this->riderWithPaymentMethod();
        $removed = PaymentMethod::factory()->for($rider->billingProfile)->create();
        $removed->delete();
        $this->actingAs($rider);

        $this->formRequest(StoreTripPaymentRequest::class)
            ->post(['payment_method_id' => $removed->id])
            ->assertValidationFailed()
            ->assertValidationErrors(['payment_method_id']);
    }

    #[Test]
    public function a_rider_with_no_billing_profile_fails_validation(): void
    {
        $this->actingAs(User::factory()->create());
        $other = $this->riderWithPaymentMethod();

        $this->formRequest(StoreTripPaymentRequest::class)
            ->post(['payment_method_id' => $other->billingProfile->default_payment_method_id])
            ->assertValidationFailed()
            ->assertValidationErrors(['payment_method_id']);
    }
}

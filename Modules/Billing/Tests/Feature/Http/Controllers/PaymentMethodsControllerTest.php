<?php

namespace Modules\Billing\Tests\Feature\Http\Controllers;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Billing\Models\BillingProfile;
use Modules\Billing\Models\PaymentMethod;
use Modules\Billing\Tests\Support\FakesPaymentProvider;
use Modules\Users\Enums\Channel;
use Modules\Users\Enums\Role;
use Modules\Users\Models\User;
use Modules\Users\Tests\Support\CreatesUsersWithRoles;
use Modules\Users\Tests\Support\StartsNextRequest;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

/**
 * The rider's payment method routes, with the fake payment provider: a started setup saves a test card at
 * once, as Stripe's webhook would.
 */
class PaymentMethodsControllerTest extends TestCase
{
    use CreatesUsersWithRoles,
        FakesPaymentProvider,
        RefreshDatabase,
        StartsNextRequest;

    #[Test]
    public function a_first_setup_returns_201_with_a_client_secret_and_the_card_becomes_the_default(): void
    {
        $this->freezeTime();
        $rider = User::factory()->create();

        $response = $this->withToken($this->tokenFor($rider, Channel::UserApp))
            ->postJson(route('payment-methods.store'))
            ->assertCreated();

        $this->assertMatchesRegularExpression('/^seti_fake_secret_\w{24}$/', $response->json('data.client_secret'));
        $response->assertJsonCount(1, 'data');
        $profile = BillingProfile::query()->sole();
        $paymentMethod = PaymentMethod::query()->sole();
        $this->assertSame($rider->id, $profile->user_id);
        $this->assertSame($paymentMethod->id, $profile->default_payment_method_id);
        $this->assertSame('visa', $profile->pm_type);
        $this->assertSame('4242', $profile->pm_last_four);
        $this->assertSame($profile->id, $paymentMethod->billing_profile_id);
        $this->assertSame('visa', $paymentMethod->brand);
        $this->assertSame('4242', $paymentMethod->last4);
        $this->assertSame((int) now()->addYear()->format('n'), $paymentMethod->exp_month);
        $this->assertSame((int) now()->addYear()->format('Y'), $paymentMethod->exp_year);
    }

    #[Test]
    public function a_second_setup_keeps_one_profile_and_the_first_default(): void
    {
        $token = $this->tokenFor(User::factory()->create(), Channel::UserApp);
        $this->withToken($token)->postJson(route('payment-methods.store'))->assertCreated();
        $first = PaymentMethod::query()->sole();

        $this->startNextRequest();
        $this->fakePaymentProvider()->paymentMethods()->returns(brand: 'mastercard', last4: '0005', expMonth: 8, expYear: 2029);
        $this->withToken($token)->postJson(route('payment-methods.store'))->assertCreated();

        $profile = BillingProfile::query()->sole();
        $this->assertSame(2, PaymentMethod::query()->count());
        $this->assertSame($first->id, $profile->default_payment_method_id);
        $this->assertSame('visa', $profile->pm_type);
    }

    #[Test]
    public function a_provider_failure_on_setup_returns_503_and_saves_no_card(): void
    {
        $this->fakePaymentProvider()->paymentMethods()->fails();

        $this->withToken($this->tokenFor(User::factory()->create(), Channel::UserApp))
            ->postJson(route('payment-methods.store'))
            ->assertServiceUnavailable()
            ->assertJsonPath('message', 'The payment provider is unavailable.');

        $this->assertSame(0, PaymentMethod::query()->count());
    }

    #[Test]
    public function the_rider_lists_their_cards_that_are_not_removed_newest_first(): void
    {
        $profile = BillingProfile::factory()->withDefaultPaymentMethod()->create();
        $default = $profile->defaultPaymentMethod;
        $newer = PaymentMethod::factory()->for($profile)->create(['brand' => 'mastercard', 'last4' => '0005', 'exp_month' => 8, 'exp_year' => 2029]);
        PaymentMethod::factory()->for($profile)->create()->delete();
        PaymentMethod::factory()->create();

        $this->withToken($this->tokenFor($profile->user, Channel::UserApp))
            ->getJson(route('payment-methods.index'))
            ->assertOk()
            ->assertExactJson(['data' => [
                ['id' => $newer->id, 'brand' => 'mastercard', 'last4' => '0005', 'exp_month' => 8, 'exp_year' => 2029, 'is_default' => false],
                ['id' => $default->id, 'brand' => $default->brand, 'last4' => $default->last4, 'exp_month' => $default->exp_month, 'exp_year' => $default->exp_year, 'is_default' => true],
            ]]);
    }

    #[Test]
    public function a_rider_with_no_billing_profile_gets_an_empty_list(): void
    {
        $this->withToken($this->tokenFor(User::factory()->create(), Channel::UserApp))
            ->getJson(route('payment-methods.index'))
            ->assertOk()
            ->assertExactJson(['data' => []]);
    }

    #[Test]
    public function the_rider_makes_another_card_the_default(): void
    {
        $profile = BillingProfile::factory()->withDefaultPaymentMethod()->create();
        $card = PaymentMethod::factory()->for($profile)->create(['brand' => 'mastercard', 'last4' => '0005', 'exp_month' => 8, 'exp_year' => 2029]);

        $this->withToken($this->tokenFor($profile->user, Channel::UserApp))
            ->putJson(route('payment-methods.update', $card))
            ->assertOk()
            ->assertExactJson(['data' => ['id' => $card->id, 'brand' => 'mastercard', 'last4' => '0005', 'exp_month' => 8, 'exp_year' => 2029, 'is_default' => true]]);

        $profile->refresh();
        $this->assertSame($card->id, $profile->default_payment_method_id);
        $this->assertSame('mastercard', $profile->pm_type);
        $this->assertSame('0005', $profile->pm_last_four);
    }

    #[Test]
    public function making_the_current_default_the_default_changes_nothing_and_calls_no_provider(): void
    {
        $profile = BillingProfile::factory()->withDefaultPaymentMethod()->create();
        $this->fakePaymentProvider()->paymentMethods()->fails();

        $this->withToken($this->tokenFor($profile->user, Channel::UserApp))
            ->putJson(route('payment-methods.update', $profile->default_payment_method_id))
            ->assertOk()
            ->assertJsonPath('data.is_default', true);

        $this->assertSame($profile->default_payment_method_id, $profile->refresh()->default_payment_method_id);
    }

    #[Test]
    public function a_provider_failure_on_a_default_change_returns_503_and_keeps_the_default(): void
    {
        $profile = BillingProfile::factory()->withDefaultPaymentMethod()->create();
        $card = PaymentMethod::factory()->for($profile)->create();
        $this->fakePaymentProvider()->paymentMethods()->fails();

        $this->withToken($this->tokenFor($profile->user, Channel::UserApp))
            ->putJson(route('payment-methods.update', $card))
            ->assertServiceUnavailable();

        $this->assertNotSame($card->id, $profile->refresh()->default_payment_method_id);
    }

    #[Test]
    public function removing_the_default_returns_409_and_keeps_it(): void
    {
        $profile = BillingProfile::factory()->withDefaultPaymentMethod()->create();

        $this->withToken($this->tokenFor($profile->user, Channel::UserApp))
            ->deleteJson(route('payment-methods.destroy', $profile->default_payment_method_id))
            ->assertConflict()
            ->assertJsonPath('message', 'Choose another default payment method first.');

        $this->assertNotSoftDeleted($profile->defaultPaymentMethod);
    }

    #[Test]
    public function removing_a_card_that_is_not_the_default_returns_204_and_soft_deletes_it(): void
    {
        $profile = BillingProfile::factory()->withDefaultPaymentMethod()->create();
        $card = PaymentMethod::factory()->for($profile)->create();

        $this->withToken($this->tokenFor($profile->user, Channel::UserApp))
            ->deleteJson(route('payment-methods.destroy', $card))
            ->assertNoContent();

        $this->assertSoftDeleted($card);
    }

    #[Test]
    public function a_provider_failure_on_a_removal_returns_503_and_keeps_the_card(): void
    {
        $profile = BillingProfile::factory()->withDefaultPaymentMethod()->create();
        $card = PaymentMethod::factory()->for($profile)->create();
        $this->fakePaymentProvider()->paymentMethods()->fails();

        $this->withToken($this->tokenFor($profile->user, Channel::UserApp))
            ->deleteJson(route('payment-methods.destroy', $card))
            ->assertServiceUnavailable();

        $this->assertNotSoftDeleted($card);
    }

    #[Test]
    #[TestWith(['putJson', 'payment-methods.update'])]
    #[TestWith(['deleteJson', 'payment-methods.destroy'])]
    public function another_riders_card_and_a_removed_card_give_404(string $method, string $route): void
    {
        $profile = BillingProfile::factory()->withDefaultPaymentMethod()->create();
        $removed = PaymentMethod::factory()->for($profile)->create();
        $removed->delete();
        $othersCard = PaymentMethod::factory()->create();
        $token = $this->tokenFor($profile->user, Channel::UserApp);

        $this->withToken($token)->{$method}(route($route, $othersCard))->assertNotFound();
        $this->startNextRequest();
        $this->withToken($token)->{$method}(route($route, $removed))->assertNotFound();

        $this->assertNotSoftDeleted($othersCard);
    }

    #[Test]
    #[TestWith(['getJson', 'payment-methods.index'])]
    #[TestWith(['postJson', 'payment-methods.store'])]
    #[TestWith(['putJson', 'payment-methods.update'])]
    #[TestWith(['deleteJson', 'payment-methods.destroy'])]
    public function a_guest_is_unauthenticated(string $method, string $route): void
    {
        $this->{$method}(route($route, ['paymentMethod' => 1]))->assertUnauthorized();
    }

    #[Test]
    #[TestWith([Channel::DriverApp, Role::Driver, 'getJson', 'payment-methods.index'])]
    #[TestWith([Channel::DriverApp, Role::Driver, 'postJson', 'payment-methods.store'])]
    #[TestWith([Channel::DriverApp, Role::Driver, 'putJson', 'payment-methods.update'])]
    #[TestWith([Channel::DriverApp, Role::Driver, 'deleteJson', 'payment-methods.destroy'])]
    #[TestWith([Channel::AdminPanel, Role::Admin, 'getJson', 'payment-methods.index'])]
    #[TestWith([Channel::AdminPanel, Role::Admin, 'postJson', 'payment-methods.store'])]
    #[TestWith([Channel::AdminPanel, Role::Admin, 'putJson', 'payment-methods.update'])]
    #[TestWith([Channel::AdminPanel, Role::Admin, 'deleteJson', 'payment-methods.destroy'])]
    public function a_driver_app_or_admin_panel_token_is_forbidden(Channel $channel, Role $role, string $method, string $route): void
    {
        $user = $this->userWithRole($role);
        $profile = BillingProfile::factory()->withDefaultPaymentMethod()->for($user)->create();
        $card = PaymentMethod::factory()->for($profile)->create();

        $this->withToken($this->tokenFor($user, $channel))
            ->{$method}(route($route, ['paymentMethod' => $card->id]))
            ->assertForbidden();

        $this->assertNotSoftDeleted($card);
        $this->assertSame(2, PaymentMethod::query()->count());
    }
}

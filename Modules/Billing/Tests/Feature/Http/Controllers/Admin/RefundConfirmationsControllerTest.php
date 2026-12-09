<?php

namespace Modules\Billing\Tests\Feature\Http\Controllers\Admin;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Testing\TestResponse;
use Modules\Audit\Models\AuditEntry;
use Modules\Billing\Events\PaymentRefunded;
use Modules\Billing\Models\Payment;
use Modules\Billing\Models\Refund;
use Modules\Billing\Payments\FakePayments;
use Modules\Billing\Tests\Support\FakesPaymentProvider;
use Modules\Shared\Support\Money;
use Modules\Users\Enums\Channel;
use Modules\Users\Enums\Role;
use Modules\Users\Models\User;
use Modules\Users\Tests\Support\CreatesUsersWithRoles;
use Money\Currency;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class RefundConfirmationsControllerTest extends TestCase
{
    use CreatesUsersWithRoles,
        FakesPaymentProvider,
        RefreshDatabase;

    private FakePayments $provider;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->provider = $this->fakePaymentProvider()->payments();
        $this->admin = $this->userWithRole(Role::Admin);
        Event::fake([PaymentRefunded::class]);
    }

    /**
     * The first request made the refund at the provider, and its answer was lost.
     */
    #[Test]
    public function an_admin_sends_a_refund_with_no_answer_again_and_the_money_moves_once(): void
    {
        $refund = $this->refundWithNoAnswer();

        $this->retry($refund)
            ->assertOk()
            ->assertJsonPath('data.id', $refund->id)
            ->assertJsonPath('data.is_confirmed', true);

        $this->assertStringStartsWith('re_fake_', $refund->fresh()->provider_reference_id);
        $this->assertCount(1, $this->provider->refunded());
        $this->assertSame(1, AuditEntry::query()->count());
        Event::assertDispatchedTimes(PaymentRefunded::class, 1);
        Event::assertDispatched(PaymentRefunded::class, fn (PaymentRefunded $event): bool => $event->refund->is($refund));
    }

    #[Test]
    public function a_refund_that_never_reached_the_provider_is_made_by_the_retry(): void
    {
        $refund = Refund::factory()->create(['provider_reference_id' => null]);

        $this->retry($refund)->assertOk();

        $this->assertNotNull($refund->fresh()->provider_reference_id);
        $this->assertSame([$refund->payment_id], array_column($this->provider->refunded(), 'payment'));
    }

    #[Test]
    public function a_retry_the_provider_refuses_gets_422_and_deletes_the_refund_and_frees_its_amount(): void
    {
        $refund = Refund::factory()->create(['provider_reference_id' => null]);
        $this->provider->declines('charge_disputed');

        $this->retry($refund)
            ->assertUnprocessable()
            ->assertJsonPath('message', 'The payment provider refused the refund.');

        $this->assertSame(0, Refund::query()->count());
        $this->assertTrue($refund->payment->fresh()->getRefundedAmount()->isZero());
        Event::assertNotDispatched(PaymentRefunded::class);
    }

    #[Test]
    public function a_retry_with_no_answer_again_gets_503_and_the_refund_stays(): void
    {
        $refund = Refund::factory()->create(['provider_reference_id' => null]);
        $this->provider->timesOut();

        $this->retry($refund)->assertServiceUnavailable();

        $this->assertNull($refund->fresh()->provider_reference_id);
        Event::assertNotDispatched(PaymentRefunded::class);
    }

    #[Test]
    public function a_refund_the_provider_already_accepted_gets_409_and_no_second_event(): void
    {
        $refund = Refund::factory()->create();

        $this->retry($refund)
            ->assertConflict()
            ->assertJsonPath('message', 'The payment provider already accepted this refund.');

        $this->assertSame(0, $this->provider->callCount());
        Event::assertNotDispatched(PaymentRefunded::class);
    }

    #[Test]
    public function a_missing_refund_gets_404(): void
    {
        $this->withToken($this->tokenFor($this->admin, Channel::AdminPanel))
            ->postJson(route('admin.refunds.confirmation.store', 999999))
            ->assertNotFound();
    }

    #[Test]
    public function a_rider_on_the_admin_panel_an_admin_on_the_user_app_and_a_guest_cannot_retry(): void
    {
        $refund = Refund::factory()->create(['provider_reference_id' => null]);

        $this->postJson(route('admin.refunds.confirmation.store', $refund))->assertUnauthorized();
        $this->withToken($this->tokenFor($this->userWithRole(Role::Rider), Channel::AdminPanel))
            ->postJson(route('admin.refunds.confirmation.store', $refund))
            ->assertForbidden();
        $this->app['auth']->forgetGuards();
        $this->withToken($this->tokenFor($this->admin, Channel::UserApp))
            ->postJson(route('admin.refunds.confirmation.store', $refund))
            ->assertForbidden();

        $this->assertSame(0, $this->provider->callCount());
    }

    private function retry(Refund $refund): TestResponse
    {
        return $this->withToken($this->tokenFor($this->admin, Channel::AdminPanel))
            ->postJson(route('admin.refunds.confirmation.store', $refund));
    }

    /**
     * A refund an admin asked for through the route, whose answer from the provider was lost.
     */
    private function refundWithNoAnswer(): Refund
    {
        $payment = Payment::factory()->succeeded()->create(['currency' => 'AED', 'amount' => Money::fromInt(2000, new Currency('AED'))]);
        $this->provider->timesOut();
        $this->withToken($this->tokenFor($this->admin, Channel::AdminPanel))
            ->postJson(route('admin.payments.refunds.store', $payment), ['amount' => 500, 'reason' => 'Why'])
            ->assertServiceUnavailable();
        $this->app['auth']->forgetGuards();

        return Refund::query()->sole();
    }
}

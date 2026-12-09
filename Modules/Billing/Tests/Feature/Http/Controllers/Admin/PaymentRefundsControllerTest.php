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

class PaymentRefundsControllerTest extends TestCase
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

    #[Test]
    public function an_admin_refunds_a_part_of_a_succeeded_payment_and_gets_the_refund(): void
    {
        $payment = $this->succeededPayment(2000);

        $response = $this->refund($payment, ['amount' => 500, 'reason' => 'The driver took a wrong road.'])->assertCreated();

        $refund = Refund::query()->sole();
        $this->assertSame($payment->id, $refund->payment_id);
        $this->assertTrue($refund->amount->equals(Money::fromInt(500, new Currency('AED'))));
        $this->assertStringStartsWith('re_fake_', $refund->provider_reference_id);
        $this->assertSame([['payment' => $payment->id, 'amount' => '500', 'currency' => 'AED']], $this->provider->refunded());
        $response
            ->assertJsonPath('data.id', $refund->id)
            ->assertJsonPath('data.payment_id', $payment->id)
            ->assertJsonPath('data.currency', 'AED')
            ->assertJsonPath('data.amount.raw', '500')
            ->assertJsonPath('data.is_confirmed', true)
            ->assertJsonMissingPath('data.provider_reference_id');
        Event::assertDispatchedTimes(PaymentRefunded::class, 1);
        Event::assertDispatched(PaymentRefunded::class, fn (PaymentRefunded $event): bool => $event->refund->is($refund));
    }

    #[Test]
    public function a_refund_leaves_one_audit_entry_with_the_amount_and_the_reason(): void
    {
        $payment = $this->succeededPayment(2000);

        $this->refund($payment, ['amount' => 2000, 'reason' => 'The driver took a wrong road.'])->assertCreated();

        $refund = Refund::query()->sole();
        $entry = AuditEntry::query()->sole();
        $this->assertSame($this->admin->id, $entry->admin_id);
        $this->assertSame('refund.created', $entry->action);
        $this->assertSame($refund->getMorphClass(), $entry->record_type);
        $this->assertSame($refund->id, $entry->record_id);
        $this->assertNull($entry->original);
        $this->assertSame([
            'payment_id' => $payment->id,
            'currency' => 'AED',
            'amount' => 2000,
            'reason' => 'The driver took a wrong road.',
        ], $entry->changes);
    }

    #[Test]
    public function a_refund_of_120_percent_gets_422_and_leaves_no_refund_and_no_audit_entry(): void
    {
        $payment = $this->succeededPayment(2000);

        $this->refund($payment, ['amount' => 2400, 'reason' => 'Too much'])
            ->assertUnprocessable()
            ->assertJsonPath('message', 'The refund is more than the amount left of the payment.');

        $this->assertSame(0, Refund::query()->count());
        $this->assertSame(0, AuditEntry::query()->count());
        $this->assertSame(0, $this->provider->callCount());
        Event::assertNotDispatched(PaymentRefunded::class);
    }

    #[Test]
    public function a_second_refund_above_what_the_payment_has_left_gets_422(): void
    {
        $payment = $this->succeededPayment(2000);
        $this->refund($payment, ['amount' => 1500, 'reason' => 'First'])->assertCreated();

        $this->refund($payment, ['amount' => 501, 'reason' => 'Second'])->assertUnprocessable();

        $this->assertSame(1, Refund::query()->count());
    }

    #[Test]
    public function a_payment_that_is_not_succeeded_gets_409(): void
    {
        $payment = Payment::factory()->failed()->create();

        $this->refund($payment, ['amount' => 1, 'reason' => 'Why'])
            ->assertConflict()
            ->assertJsonPath('message', 'Only a succeeded payment can be refunded.');

        $this->assertSame(0, Refund::query()->count());
    }

    #[Test]
    public function a_refund_the_provider_refuses_gets_422_and_is_deleted_and_dispatches_nothing(): void
    {
        $payment = $this->succeededPayment(2000);
        $this->provider->declines('charge_disputed');

        $this->refund($payment, ['amount' => 500, 'reason' => 'Why'])
            ->assertUnprocessable()
            ->assertJsonPath('message', 'The payment provider refused the refund.');

        $this->assertSame(0, Refund::query()->count());
        $this->assertSame(1, AuditEntry::query()->count());
        Event::assertNotDispatched(PaymentRefunded::class);
    }

    #[Test]
    public function a_refund_with_no_answer_gets_503_and_stays_and_dispatches_nothing(): void
    {
        $payment = $this->succeededPayment(2000);
        $this->provider->timesOut();

        $this->refund($payment, ['amount' => 500, 'reason' => 'Why'])->assertServiceUnavailable();

        $this->assertNull(Refund::query()->sole()->provider_reference_id);
        Event::assertNotDispatched(PaymentRefunded::class);
    }

    #[Test]
    public function an_invalid_refund_gets_validation_errors(): void
    {
        $this->refund($this->succeededPayment(2000), ['amount' => 0])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['amount', 'reason']);

        $this->assertSame(0, Refund::query()->count());
    }

    #[Test]
    public function a_missing_payment_gets_404(): void
    {
        $this->withToken($this->tokenFor($this->admin, Channel::AdminPanel))
            ->postJson(route('admin.payments.refunds.store', 999999), ['amount' => 1, 'reason' => 'Why'])
            ->assertNotFound();
    }

    #[Test]
    public function a_rider_on_the_admin_panel_an_admin_on_the_user_app_and_a_guest_cannot_refund(): void
    {
        $payment = $this->succeededPayment(2000);
        $payload = ['amount' => 500, 'reason' => 'Why'];

        $this->postJson(route('admin.payments.refunds.store', $payment), $payload)->assertUnauthorized();
        $this->withToken($this->tokenFor($this->userWithRole(Role::Rider), Channel::AdminPanel))
            ->postJson(route('admin.payments.refunds.store', $payment), $payload)
            ->assertForbidden();
        $this->app['auth']->forgetGuards();
        $this->withToken($this->tokenFor($this->admin, Channel::UserApp))
            ->postJson(route('admin.payments.refunds.store', $payment), $payload)
            ->assertForbidden();

        $this->assertSame(0, Refund::query()->count());
        $this->assertSame(0, $this->provider->callCount());
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function refund(Payment $payment, array $payload): TestResponse
    {
        return $this->withToken($this->tokenFor($this->admin, Channel::AdminPanel))
            ->postJson(route('admin.payments.refunds.store', $payment), $payload);
    }

    private function succeededPayment(int $minorUnits): Payment
    {
        return Payment::factory()->succeeded()->create(['currency' => 'AED', 'amount' => Money::fromInt($minorUnits, new Currency('AED'))]);
    }
}

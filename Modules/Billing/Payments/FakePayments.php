<?php

namespace Modules\Billing\Payments;

use Illuminate\Support\Str;
use Modules\Billing\Contracts\PaymentsService;
use Modules\Billing\Exceptions\PaymentProviderUnavailableException;
use Modules\Billing\Exceptions\PaymentRefusedException;
use Modules\Billing\Models\BillingProfile;
use Modules\Billing\Models\PaymentMethod;
use Modules\Shared\Support\Money;

/**
 * Payments with no outside service: every payment succeeds, unless a test says otherwise.
 *
 * The fake remembers the result of each idempotency key, as the provider does: a key it sees again gets its
 * first result, and no more money moves. A test makes the next new payment decline with declines(), or lose
 * its answer with timesOut().
 */
class FakePayments implements PaymentsService
{
    /**
     * @var array<string, string|PaymentRefusedException> the result of each key the fake ran: the reference, or the refusal
     */
    private array $results = [];

    /**
     * @var list<array{key: string, amount: string, currency: string, payment_method: string}> each time money moved
     */
    private array $moved = [];

    private int $calls = 0;

    private ?string $declineCode = null;

    private bool $timesOut = false;

    public function pay(BillingProfile $profile, PaymentMethod $paymentMethod, Money $amount, string $idempotencyKey): string
    {
        $this->calls++;

        if (! array_key_exists($idempotencyKey, $this->results)) {
            $lostAnswer = $this->run($paymentMethod, $amount, $idempotencyKey);

            if ($lostAnswer) {
                throw new PaymentProviderUnavailableException;
            }
        }

        $result = $this->results[$idempotencyKey];

        return $result instanceof PaymentRefusedException ? throw $result : $result;
    }

    /**
     * Runs a key the fake did not see yet, and remembers its result.
     *
     * @return bool whether the answer is lost
     */
    private function run(PaymentMethod $paymentMethod, Money $amount, string $idempotencyKey): bool
    {
        if ($this->declineCode) {
            [$code, $this->declineCode] = [$this->declineCode, null];
            $this->results[$idempotencyKey] = new PaymentRefusedException($code, 'pi_fake_'.Str::random(24));

            return false;
        }

        $this->moved[] = [
            'key' => $idempotencyKey,
            'amount' => $amount->getAmount(),
            'currency' => $amount->getCurrency()->getCode(),
            'payment_method' => $paymentMethod->provider_reference,
        ];
        $this->results[$idempotencyKey] = 'pi_fake_'.Str::random(24);

        [$lostAnswer, $this->timesOut] = [$this->timesOut, false];

        return $lostAnswer;
    }

    /**
     * The provider refuses the next new payment with this code.
     */
    public function declines(string $code = 'card_declined'): static
    {
        $this->declineCode = $code;

        return $this;
    }

    /**
     * The next new payment moves the money, but its answer is lost: the caller gets
     * PaymentProviderUnavailableException. A second call
     * with the same key gets the success.
     */
    public function timesOut(): static
    {
        $this->timesOut = true;

        return $this;
    }

    /**
     * How many times the fake was called, also for a key it knew.
     */
    public function callCount(): int
    {
        return $this->calls;
    }

    /**
     * Each time money moved, in order.
     *
     * @return list<array{key: string, amount: string, currency: string, payment_method: string}>
     */
    public function moved(): array
    {
        return $this->moved;
    }
}

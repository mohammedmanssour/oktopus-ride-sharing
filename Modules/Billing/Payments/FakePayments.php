<?php

namespace Modules\Billing\Payments;

use Illuminate\Support\Str;
use Modules\Billing\Contracts\PaymentsService;
use Modules\Billing\Exceptions\PaymentProviderUnavailableException;
use Modules\Billing\Exceptions\PaymentRefusedException;
use Modules\Billing\Models\Payment;
use Modules\Billing\Models\Refund;

/**
 * Payments with no outside service: every authorization, payment, release and refund succeeds, unless a
 * test says otherwise.
 *
 * The fake remembers the result of each idempotency key, as the provider does: a key it sees again gets its
 * first result, and no more money moves. A test makes the next new request decline with declines(), or lose
 * its answer with timesOut().
 */
class FakePayments implements PaymentsService
{
    /**
     * @var array<string, string|PaymentRefusedException> the result of each key the fake ran: the provider's id, or the refusal
     */
    private array $results = [];

    /**
     * @var array<string, list<array{payment: int, amount: string, currency: string}>> the requests that did their work, for each kind
     */
    private array $done = ['authorize' => [], 'pay' => [], 'release' => [], 'refund' => []];

    private int $calls = 0;

    private ?string $declineCode = null;

    private bool $timesOut = false;

    public function authorize(Payment $payment): string
    {
        return $this->answer($payment, 'authorize');
    }

    public function pay(Payment $payment): string
    {
        return $this->answer($payment, 'pay');
    }

    public function release(Payment $payment): void
    {
        $this->answer($payment, 'release');
    }

    public function refund(Refund $refund): string
    {
        return $this->answerKey($refund->idempotencyKey(), 'refund', 're_fake_'.Str::random(24), [
            'payment' => $refund->payment_id,
            'amount' => $refund->amount->getAmount(),
            'currency' => $refund->currency,
        ]);
    }

    /**
     * Answers a request. A key the fake did not see yet runs first: the next decline refuses it, or the
     * request does its work and its result is remembered. A lost answer throws after the work.
     */
    private function answer(Payment $payment, string $request): string
    {
        return $this->answerKey($payment->idempotencyKey($request), $request, $payment->provider_reference_id ?? 'pi_fake_'.Str::random(24), [
            'payment' => $payment->id,
            'amount' => $payment->amount->getAmount(),
            'currency' => $payment->currency,
        ]);
    }

    /**
     * @param  string  $providerReferenceId  the provider's id the request gets when it does its work
     * @param  array{payment: int, amount: string, currency: string}  $record  what the fake remembers of the request
     */
    private function answerKey(string $key, string $request, string $providerReferenceId, array $record): string
    {
        $this->calls++;

        if (! array_key_exists($key, $this->results) && $this->run($key, $request, $providerReferenceId, $record)) {
            throw new PaymentProviderUnavailableException;
        }

        $result = $this->results[$key];

        return $result instanceof PaymentRefusedException ? throw $result : $result;
    }

    /**
     * Runs a key the fake did not see yet, and remembers its result.
     *
     * @param  array{payment: int, amount: string, currency: string}  $record
     * @return bool whether the answer is lost
     */
    private function run(string $key, string $request, string $providerReferenceId, array $record): bool
    {
        if ($this->declineCode) {
            [$code, $this->declineCode] = [$this->declineCode, null];
            $this->results[$key] = new PaymentRefusedException($code, $providerReferenceId);

            return false;
        }

        $this->results[$key] = $providerReferenceId;
        $this->done[$request][] = $record;

        [$lostAnswer, $this->timesOut] = [$this->timesOut, false];

        return $lostAnswer;
    }

    /**
     * The provider refuses the next new request with this code.
     */
    public function declines(string $code = 'card_declined'): static
    {
        $this->declineCode = $code;

        return $this;
    }

    /**
     * The next new request does its work, but its answer is lost: the caller gets
     * PaymentProviderUnavailableException. A second call for the same payment gets the success.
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
     * Each authorization the fake made, in order.
     *
     * @return list<array{payment: int, amount: string, currency: string}>
     */
    public function authorized(): array
    {
        return $this->done['authorize'];
    }

    /**
     * Each payment that took money, in order.
     *
     * @return list<array{payment: int, amount: string, currency: string}>
     */
    public function paid(): array
    {
        return $this->done['pay'];
    }

    /**
     * Each authorization the fake gave back, in order.
     *
     * @return list<array{payment: int, amount: string, currency: string}>
     */
    public function released(): array
    {
        return $this->done['release'];
    }

    /**
     * Each refund the fake made, in order, with the payment it gave money back from.
     *
     * @return list<array{payment: int, amount: string, currency: string}>
     */
    public function refunded(): array
    {
        return $this->done['refund'];
    }
}

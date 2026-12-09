<?php

namespace Modules\Billing\Actions;

use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;
use Modules\Billing\Enums\PaymentStatus;
use Modules\Billing\Exceptions\PaymentNotRefundableException;
use Modules\Billing\Exceptions\RefundExceedsPaymentException;
use Modules\Billing\Models\Payment;
use Modules\Billing\Models\Refund;
use Modules\Shared\Support\Money;

/**
 * Gives a part or all of a succeeded payment back to the rider.
 *
 * The refund is written first, with no provider's id, while the payment row is locked. So the total of the
 * refunds of a payment is never above its amount, also with two parallel refunds: the second one waits for
 * the first row. A refund with no answer from the provider stays in the table and counts in the total.
 *
 * Then ConfirmRefund sends the refund to the payment provider and writes the answer. Inside a database
 * transaction that waits for the commit, because a rollback cannot undo money that moved. No error of the
 * provider is thrown: read the refund after the commit.
 */
class RefundPayment
{
    use AsFake,
        AsObject;

    /**
     * @param  Money  $amount  more than zero, in the payment's currency
     * @return Refund the refund that went to the provider; a refund the provider refused is deleted
     *
     * @throws PaymentNotRefundableException when the payment is not succeeded
     * @throws RefundExceedsPaymentException when the amount is more than the payment has left
     */
    public function handle(Payment $payment, Money $amount): Refund
    {
        $refund = DB::transaction(function () use ($payment, $amount): Refund {
            $payment = Payment::query()->lockForUpdate()->findOrFail($payment->id);

            if ($payment->status !== PaymentStatus::Succeeded) {
                throw new PaymentNotRefundableException;
            }

            if ($payment->getRefundedAmount()->add($amount)->greaterThan($payment->amount)) {
                throw new RefundExceedsPaymentException;
            }

            return $payment->refunds()->create(['currency' => $payment->currency, 'amount' => $amount]);
        });

        DB::afterCommit(fn () => $refund->confirm());

        return $refund;
    }
}

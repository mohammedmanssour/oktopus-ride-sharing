<?php

namespace Modules\Billing\Actions;

use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;
use Modules\Billing\Exceptions\RefundAlreadyConfirmedException;
use Modules\Billing\Models\Refund;

/**
 * Sends a refund with no answer from the payment provider again (ConfirmRefund). The request carries the
 * same idempotency key as the first one, so the money moves once: when the provider did make the refund, it
 * gives its first answer back.
 *
 * The refund row is locked during the request, so of two parallel retries the second one waits, and then
 * finds the refund confirmed or deleted. No error of the provider is thrown: read the refund after the call.
 */
class RetryRefund
{
    use AsFake,
        AsObject;

    /**
     * @return Refund the refund with the provider's id; deleted when the provider refused it; with no provider's id when there is still no answer
     *
     * @throws RefundAlreadyConfirmedException when the refund has the provider's id
     */
    public function handle(Refund $refund): Refund
    {
        return DB::transaction(function () use ($refund): Refund {
            $refund = Refund::query()->lockForUpdate()->findOrFail($refund->id);

            if ($refund->provider_reference_id) {
                throw new RefundAlreadyConfirmedException;
            }

            return $refund->confirm();
        });
    }
}

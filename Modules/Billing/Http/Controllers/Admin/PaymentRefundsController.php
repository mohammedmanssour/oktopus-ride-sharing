<?php

namespace Modules\Billing\Http\Controllers\Admin;

use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use Modules\Audit\Support\AuditAdminAction;
use Modules\Billing\Events\PaymentRefunded;
use Modules\Billing\Events\RefundCreated;
use Modules\Billing\Http\Requests\StorePaymentRefundRequest;
use Modules\Billing\Models\Payment;
use Modules\Billing\Models\Refund;
use Modules\Shared\Support\Money;
use Money\Currency;

class PaymentRefundsController extends Controller
{
    /**
     * An admin gives a part or all of a succeeded payment back to the rider, with a reason. The refund and
     * its audit entry, which holds the reason, are written in one transaction (RefundCreated). The payment
     * provider gets the refund after the commit.
     *
     * A payment that is not succeeded gives 409; an amount above what the payment has left gives 422; a
     * refund the provider refuses gives 422; no answer from the provider gives 503. PaymentRefunded follows
     * only a refund the provider accepted.
     */
    public function store(StorePaymentRefundRequest $request, Payment $payment): JsonResponse
    {
        $data = $request->toDTO();

        $refund = AuditAdminAction::make()
            ->setChangesUsing(fn (Refund $result): array => [...$result->toAuditableArray(), 'reason' => $data->reason])
            ->makeEventUsing(fn (Refund $result, array $changes): RefundCreated => new RefundCreated($request->user(), $result, $changes))
            ->watch(fn (): Refund => $payment->refund(Money::fromInt($data->amount, new Currency($payment->currency))))
            ->ensureConfirmed();

        event(new PaymentRefunded($refund));

        return fractal()
            ->item($refund)
            ->transformWith(Refund::transformer())
            ->respond(201);
    }
}

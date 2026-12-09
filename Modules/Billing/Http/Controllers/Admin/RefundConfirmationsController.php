<?php

namespace Modules\Billing\Http\Controllers\Admin;

use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use Modules\Billing\Actions\RetryRefund;
use Modules\Billing\Events\PaymentRefunded;
use Modules\Billing\Models\Refund;

class RefundConfirmationsController extends Controller
{
    /**
     * An admin sends a refund with no answer from the payment provider again, and gets the refund. The
     * request has no body. It leaves no audit entry: the entry of the refund holds the admin's decision.
     *
     * A refund the provider already accepted gives 409; a refund the provider refuses gives 422 and is
     * deleted; no answer again gives 503. PaymentRefunded follows only a refund the provider accepted.
     */
    public function store(Refund $refund): JsonResponse
    {
        $refund = RetryRefund::make()->handle($refund)->ensureConfirmed();
        event(new PaymentRefunded($refund));

        return fractal()
            ->item($refund)
            ->transformWith(Refund::transformer())
            ->respond();
    }
}

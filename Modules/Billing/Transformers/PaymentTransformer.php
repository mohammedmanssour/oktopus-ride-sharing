<?php

namespace Modules\Billing\Transformers;

use Illuminate\Support\Carbon;
use League\Fractal\TransformerAbstract;
use Modules\Billing\Models\LedgerEntry;

/**
 * A payment, for the rider who pays it: a ledger entry without the payment provider's reference and without
 * the idempotency key.
 */
class PaymentTransformer extends TransformerAbstract
{
    /**
     * @return array{status: string, amount: array<string, mixed>, currency: string, failure_code: ?string, created_at: ?Carbon, settled_at: ?Carbon}
     */
    public function transform(LedgerEntry $model): array
    {
        return [
            'status' => $model->status->value,
            'amount' => $model->amount->transform(),
            'currency' => $model->currency,
            'failure_code' => $model->failure_code,
            'created_at' => $model->created_at,
            'settled_at' => $model->settled_at,
        ];
    }
}

<?php

namespace Modules\Billing\Transformers;

use Carbon\CarbonInterface;
use League\Fractal\TransformerAbstract;
use Modules\Billing\Models\Payment;

/**
 * A payment of a trip, for its rider: the amount and the status, never the provider's id.
 */
class PaymentTransformer extends TransformerAbstract
{
    /**
     * @return array{id: int, currency: string, amount: array<string, mixed>, status: string, created_at: ?CarbonInterface}
     */
    public function transform(Payment $model): array
    {
        return [
            'id' => $model->id,
            'currency' => $model->currency,
            'amount' => $model->amount->transform(),
            'status' => $model->status->value,
            'created_at' => $model->created_at,
        ];
    }
}

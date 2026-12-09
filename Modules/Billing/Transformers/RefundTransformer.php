<?php

namespace Modules\Billing\Transformers;

use Carbon\CarbonInterface;
use League\Fractal\TransformerAbstract;
use Modules\Billing\Models\Refund;

/**
 * A refund of a payment, for an admin: the amount, and whether the payment provider accepted it. Never the
 * provider's id.
 */
class RefundTransformer extends TransformerAbstract
{
    /**
     * @return array{id: int, payment_id: int, currency: string, amount: array<string, mixed>, is_confirmed: bool, created_at: ?CarbonInterface}
     */
    public function transform(Refund $model): array
    {
        return [
            'id' => $model->id,
            'payment_id' => $model->payment_id,
            'currency' => $model->currency,
            'amount' => $model->amount->transform(),
            'is_confirmed' => (bool) $model->provider_reference_id,
            'created_at' => $model->created_at,
        ];
    }
}

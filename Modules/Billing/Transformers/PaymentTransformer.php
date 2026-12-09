<?php

namespace Modules\Billing\Transformers;

use Carbon\CarbonInterface;
use League\Fractal\Resource\Collection;
use League\Fractal\TransformerAbstract;
use Modules\Billing\Models\Payment;
use Modules\Billing\Models\Refund;

/**
 * A payment of a trip, for its rider: the amount and the status, never the provider's id. The refunds
 * include is for an admin, and the controller chooses it: a client cannot ask for one.
 */
class PaymentTransformer extends TransformerAbstract
{
    /**
     * @var list<string>
     */
    protected array $availableIncludes = ['refunds'];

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

    /**
     * The refunds of the payment, also the ones with no answer from the provider yet.
     */
    public function includeRefunds(Payment $model): Collection
    {
        return $this->collection($model->refunds, Refund::transformer());
    }
}

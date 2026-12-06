<?php

namespace Modules\Billing\Transformers;

use League\Fractal\TransformerAbstract;
use Modules\Billing\Models\PaymentMethod;

/**
 * A saved card, for its rider: display data only, never the provider's reference.
 */
class PaymentMethodTransformer extends TransformerAbstract
{
    /**
     * @return array{id: int, brand: string, last4: string, exp_month: int, exp_year: int, is_default: bool}
     */
    public function transform(PaymentMethod $model): array
    {
        return [
            'id' => $model->id,
            'brand' => $model->brand,
            'last4' => $model->last4,
            'exp_month' => $model->exp_month,
            'exp_year' => $model->exp_year,
            'is_default' => $model->isDefault(),
        ];
    }
}

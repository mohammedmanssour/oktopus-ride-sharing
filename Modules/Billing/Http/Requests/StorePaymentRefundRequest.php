<?php

namespace Modules\Billing\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Modules\Billing\Data\RefundData;

class StorePaymentRefundRequest extends FormRequest
{
    /**
     * The amount is in minor units of the payment's currency. The length of the reason is counted after
     * trimming.
     *
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'amount' => ['required', 'integer', 'min:1'],
            'reason' => ['required', 'string', 'max:1000'],
        ];
    }

    public function toDTO(): RefundData
    {
        return RefundData::fromRequest($this);
    }

    /**
     * Trims the reason here as well as in the global middleware, so the request alone guarantees it.
     */
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('reason'))) {
            $this->merge(['reason' => trim($this->input('reason'))]);
        }
    }
}

<?php

namespace Modules\Billing\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;

/**
 * The payment method a rider pays an unpaid trip with: one of their own that is not removed. It has one plain
 * value, so it has no Data object.
 */
class StoreTripPaymentRequest extends FormRequest
{
    /**
     * @return array<string, array<int, string|Exists>>
     */
    public function rules(): array
    {
        return [
            'payment_method_id' => ['required', 'integer', $this->ridersPaymentMethod()],
        ];
    }

    private function ridersPaymentMethod(): Exists
    {
        return Rule::exists('payment_methods', 'id')
            ->where('billing_profile_id', $this->user()->billingProfile?->id ?? 0)
            ->withoutTrashed();
    }
}

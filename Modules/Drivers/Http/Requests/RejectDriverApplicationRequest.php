<?php

namespace Modules\Drivers\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Modules\Drivers\Data\DriverApplicationRejectionData;

class RejectDriverApplicationRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request. The length is counted after trimming.
     *
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'rejection_reason' => ['required', 'string', 'max:1000'],
        ];
    }

    public function toDTO(): DriverApplicationRejectionData
    {
        return DriverApplicationRejectionData::fromRequest($this);
    }

    /**
     * Trims the reason here as well as in the global middleware, so the request alone guarantees it.
     */
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('rejection_reason'))) {
            $this->merge(['rejection_reason' => trim($this->input('rejection_reason'))]);
        }
    }
}

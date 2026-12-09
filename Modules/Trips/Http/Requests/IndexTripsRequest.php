<?php

namespace Modules\Trips\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Enum;
use Modules\Trips\Enums\TripStatus;

/**
 * The filter of a trip list: one trip status, or none. It has one plain value, so it has no Data object.
 */
class IndexTripsRequest extends FormRequest
{
    /**
     * @return array<string, array<int, string|Enum>>
     */
    public function rules(): array
    {
        return [
            'status' => ['sometimes', Rule::enum(TripStatus::class)],
        ];
    }
}

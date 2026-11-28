<?php

namespace Modules\Cities\Http\Requests;

use Illuminate\Validation\Rule;

/**
 * A full update of a city: the same fields and rules as a new city, all
 * required. The name stays unique among the other cities.
 */
class UpdateCityRequest extends StoreCityRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'name' => ['required', 'string', 'max:255', Rule::unique('cities', 'name')->ignore($this->route('city'))],
        ];
    }
}

<?php

namespace Modules\Trips\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Modules\Trips\Data\TripRequestData;

class StoreTripRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'city_id' => ['required', 'integer', 'exists:cities,id'],
            'pickup.latitude' => ['required', 'numeric', 'between:-90,90'],
            'pickup.longitude' => ['required', 'numeric', 'between:-180,180'],
            'dropoff.latitude' => ['required', 'numeric', 'between:-90,90'],
            'dropoff.longitude' => ['required', 'numeric', 'between:-180,180'],
        ];
    }

    public function toDTO(): TripRequestData
    {
        return TripRequestData::fromRequest($this);
    }
}

<?php

namespace Modules\Drivers\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Modules\Drivers\Data\DriverPositionData;

class UpdateDriverPositionRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
        ];
    }

    public function toDTO(): DriverPositionData
    {
        return DriverPositionData::fromRequest($this);
    }
}

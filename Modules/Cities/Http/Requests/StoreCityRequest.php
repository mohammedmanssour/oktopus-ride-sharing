<?php

namespace Modules\Cities\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Modules\Cities\Data\CityData;
use Modules\Cities\Data\TariffData;
use Modules\Shared\Rules\Percent;

class StoreCityRequest extends FormRequest
{
    /**
     * The largest fare the tariff columns hold, in minor units.
     */
    private const int MaxFare = 2147483647;

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $fare = ['required', 'integer', 'min:0', 'max:'.self::MaxFare];

        return [
            'name' => ['required', 'string', 'max:255', Rule::unique('cities', 'name')],
            'currency' => ['required', 'string', Rule::in(config('cities.currencies'))],
            'base_fare' => $fare,
            'per_km_fare' => $fare,
            'per_minute_fare' => $fare,
            'minimum_fare' => $fare,
            'platform_fee' => ['required', new Percent],
        ];
    }

    /**
     * The body is flat; the tariff fields become a nested TariffData. The rules
     * list the currency before the fares, so validated() gives it first.
     */
    public function toDTO(): CityData
    {
        return CityData::fromArray([
            'name' => $this->validated('name'),
            'tariff' => TariffData::fromRequest($this),
        ]);
    }
}

<?php

namespace Modules\Drivers\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\File;
use Modules\Drivers\Data\DriverApplicationData;

class StoreDriverApplicationRequest extends FormRequest
{
    /**
     * The largest licence image, in kilobytes: 5 MB.
     */
    private const int MaxImageKilobytes = 5 * 1024;

    /**
     * Get the validation rules that apply to the request. "Today" is the app time zone, read from the clock.
     *
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'vehicle_plate' => ['required', 'string', 'max:32'],
            'licence_number' => ['required', 'string', 'max:32'],
            'licence_expires_at' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'licence_image' => ['required', File::types(['jpg', 'jpeg', 'png', 'pdf'])->max(self::MaxImageKilobytes)],
        ];
    }

    public function toDTO(): DriverApplicationData
    {
        return DriverApplicationData::fromRequest($this);
    }
}

<?php

namespace Modules\Drivers\Data;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use MohammedManssour\DTO\Concerns\AsDTO;

/**
 * What a user sends to become a driver. The licence number is trimmed, upper case and
 * without spaces, so "ab 123" and "AB123" are one licence; the plate is trimmed and upper case.
 */
class DriverApplicationData
{
    use AsDTO;

    public string $vehicle_plate;

    public string $licence_number;

    public Carbon $licence_expires_at;

    public UploadedFile $licence_image;

    public function setVehiclePlate(string $vehiclePlate): void
    {
        $this->vehicle_plate = Str::upper(trim($vehiclePlate));
    }

    public function setLicenceNumber(string $licenceNumber): void
    {
        $this->licence_number = Str::upper(preg_replace('/\s+/', '', $licenceNumber));
    }

    public function setLicenceExpiresAt(string|Carbon $licenceExpiresAt): void
    {
        $this->licence_expires_at = Carbon::parse($licenceExpiresAt)->startOfDay();
    }
}

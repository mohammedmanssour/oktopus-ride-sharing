<?php

namespace Modules\Trips\Actions;

use Illuminate\Database\UniqueConstraintViolationException;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;
use Modules\Cities\Models\City;
use Modules\Trips\Data\TripRequestData;
use Modules\Trips\Enums\TripStatus;
use Modules\Trips\Exceptions\OpenTripExistsException;
use Modules\Trips\Exceptions\TripDistanceOutOfRangeException;
use Modules\Trips\Models\Trip;
use Modules\Trips\Support\Distance;
use Modules\Users\Models\User;
use Throwable;

/**
 * A rider requests a trip: a new requested trip, priced with the city's current tariff from its straight-line distance.
 *
 * The check in code gives the clear error first. Two requests at once can both pass it, so the
 * partial unique index has the last word, and its violation becomes the same error.
 */
class RequestTrip
{
    use AsFake,
        AsObject;

    /**
     * @throws TripDistanceOutOfRangeException
     * @throws OpenTripExistsException
     */
    public function handle(User $rider, TripRequestData $data): Trip
    {
        $metres = Distance::straightLineMetres($data->pickup, $data->dropoff);

        if ($metres < Trip::MinimumDistanceMetres || $metres > Trip::MaximumDistanceMetres) {
            throw new TripDistanceOutOfRangeException;
        }

        $this->ensureRiderHasNoOpenTrip($rider);

        $tariff = City::query()->findOrFail($data->city_id)->currentTariff()->firstOrFail();

        try {
            return Trip::query()->create([
                'rider_id' => $rider->id,
                'city_id' => $data->city_id,
                'tariff_id' => $tariff->id,
                'pickup' => $data->pickup,
                'dropoff' => $data->dropoff,
                'distance_metres' => $metres,
                'currency' => $tariff->currency,
                'estimate' => EstimateTrip::make()->handle($tariff, $metres),
                'status' => TripStatus::Requested,
            ]);
        } catch (UniqueConstraintViolationException $exception) {
            throw $this->conflictFor($exception);
        }
    }

    private function ensureRiderHasNoOpenTrip(User $rider): void
    {
        if ($rider->trips()->whereIn('status', TripStatus::open())->exists()) {
            throw new OpenTripExistsException;
        }
    }

    /**
     * Maps a unique-index violation to the error its check in code gives, by index name.
     */
    private function conflictFor(UniqueConstraintViolationException $exception): Throwable
    {
        return str_contains($exception->getMessage(), Trip::OpenRiderIndex)
            ? new OpenTripExistsException
            : $exception;
    }
}

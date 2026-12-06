<?php

namespace Modules\Trips\Actions;

use Illuminate\Database\UniqueConstraintViolationException;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;
use Modules\Cities\Models\City;
use Modules\Trips\Contracts\MapsProvider;
use Modules\Trips\Data\TripRequestData;
use Modules\Trips\Enums\TripStatus;
use Modules\Trips\Exceptions\JourneyUnavailableException;
use Modules\Trips\Exceptions\NoRoadJourneyException;
use Modules\Trips\Exceptions\OpenTripExistsException;
use Modules\Trips\Exceptions\TripDistanceOutOfRangeException;
use Modules\Trips\Models\Trip;
use Modules\Users\Models\User;
use Throwable;

/**
 * A rider requests a trip: a new requested trip, priced with the city's current tariff from its journey.
 *
 * An open trip is refused before the maps provider call. The distance limits apply to the road distance.
 *
 * The open-trip check in code gives the clear error first. Two requests at once can both pass it, so the
 * partial unique index has the last word, and its violation becomes the same error.
 */
class RequestTrip
{
    use AsFake,
        AsObject;

    public function __construct(private readonly MapsProvider $maps) {}

    /**
     * @throws TripDistanceOutOfRangeException
     * @throws OpenTripExistsException
     * @throws JourneyUnavailableException
     * @throws NoRoadJourneyException
     */
    public function handle(User $rider, TripRequestData $data): Trip
    {
        if ($rider->hasOpenTrip()) {
            throw new OpenTripExistsException;
        }

        $journey = $this->maps->journey($data->pickup, $data->dropoff);

        if ($journey->metres < Trip::MinimumDistanceMetres || $journey->metres > Trip::MaximumDistanceMetres) {
            throw new TripDistanceOutOfRangeException;
        }

        $tariff = City::query()->findOrFail($data->city_id)->currentTariff()->firstOrFail();

        try {
            return Trip::query()->create([
                'rider_id' => $rider->id,
                'city_id' => $data->city_id,
                'tariff_id' => $tariff->id,
                'pickup' => $data->pickup,
                'dropoff' => $data->dropoff,
                'distance_metres' => $journey->metres,
                'predicted_seconds' => $journey->seconds,
                'currency' => $tariff->currency,
                'estimate' => EstimateTrip::make()->handle($tariff, $journey->metres, $journey->seconds),
                'status' => TripStatus::Requested,
            ]);
        } catch (UniqueConstraintViolationException $exception) {
            throw $this->conflictFor($exception);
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

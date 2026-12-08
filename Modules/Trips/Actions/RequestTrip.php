<?php

namespace Modules\Trips\Actions;

use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Log;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;
use Modules\Billing\Actions\CheckRiderMayRequestTrip;
use Modules\Billing\Exceptions\PaymentMethodRequiredException;
use Modules\Billing\Exceptions\UnpaidTripException;
use Modules\Cities\Models\City;
use Modules\Shared\Support\Distance;
use Modules\Trips\Contracts\MapsProvider;
use Modules\Trips\Data\TripRequestData;
use Modules\Trips\Enums\TripStatus;
use Modules\Trips\Exceptions\JourneyUnavailableException;
use Modules\Trips\Exceptions\NoRoadJourneyException;
use Modules\Trips\Exceptions\OpenTripAsDriverException;
use Modules\Trips\Exceptions\OpenTripExistsException;
use Modules\Trips\Exceptions\TripDistanceOutOfRangeException;
use Modules\Trips\Models\Trip;
use Modules\Users\Models\User;
use Throwable;

/**
 * A rider requests a trip: a new requested trip, priced with the city's current tariff from its journey.
 *
 * When the maps provider gives no journey, the trip falls back to the straight-line distance with no
 * predicted duration, and its estimate is approximate. The fallback is logged with its reason. "No road
 * joins the points" is an answer, not a failure: it refuses the trip.
 *
 * An open trip, then an open trip the user drives (open point 17), then a rider Billing does not allow (no
 * default payment method), then a rider with a completed trip that is not fully paid, is refused before the
 * maps provider call, so a refused request costs no call.
 * The distance limits apply to the distance in use: the road distance, or the straight-line distance during
 * the fallback.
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
     * @throws OpenTripAsDriverException
     * @throws PaymentMethodRequiredException
     * @throws UnpaidTripException
     * @throws NoRoadJourneyException
     */
    public function handle(User $rider, TripRequestData $data): Trip
    {
        if ($rider->hasOpenTrip()) {
            throw new OpenTripExistsException;
        }

        if ($rider->hasOpenTripAsADriver()) {
            throw new OpenTripAsDriverException;
        }

        CheckRiderMayRequestTrip::make()->handle($rider);

        try {
            $journey = $this->maps->journey($data->pickup, $data->dropoff);
            [$metres, $seconds, $isApproximate] = [$journey->metres, $journey->seconds, false];
        } catch (JourneyUnavailableException $failure) {
            $this->logFallback($failure);
            [$metres, $seconds, $isApproximate] = [Distance::straightLineMetres($data->pickup, $data->dropoff), null, true];
        }

        if ($metres < Trip::MinimumDistanceMetres || $metres > Trip::MaximumDistanceMetres) {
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
                'distance_metres' => $metres,
                'predicted_seconds' => $seconds,
                'currency' => $tariff->currency,
                'estimate' => CalculateFare::make()->handle($tariff, $metres, $seconds),
                'estimate_is_approximate' => $isApproximate,
                'status' => TripStatus::Requested,
            ]);
        } catch (UniqueConstraintViolationException $exception) {
            throw $this->conflictFor($exception);
        }
    }

    /**
     * One warning per fallback. It holds no coordinates (they show where the rider is) and no trip id
     * (the trip does not exist yet).
     */
    private function logFallback(JourneyUnavailableException $failure): void
    {
        Log::warning('The maps provider gave no journey; the trip estimate is approximate.', [
            'provider' => config('trips.maps.provider'),
            'reason' => $failure->reason->value,
            'http_status' => $failure->httpStatus,
            'attempts' => $failure->attempts,
            'message' => $failure->getMessage(),
        ]);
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

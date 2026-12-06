<?php

namespace Modules\Trips\Maps;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Modules\Shared\Support\Point;
use Modules\Trips\Contracts\MapsProvider;
use Modules\Trips\Data\JourneyData;
use Modules\Trips\Exceptions\JourneyUnavailableException;
use Modules\Trips\Exceptions\NoRoadJourneyException;

/**
 * The Google Maps Routes API, without traffic, the same as OSRM. It answers whole metres and a
 * duration string in seconds, such as "754s". An answer with no routes means that no road joins the points.
 */
class GoogleMapsProvider implements MapsProvider
{
    private const string ComputeRoutesUrl = 'https://routes.googleapis.com/directions/v2:computeRoutes';

    public function __construct(private readonly string $apiKey) {}

    public function journey(Point $pickup, Point $dropoff): JourneyData
    {
        $response = $this->computeRoutes($pickup, $dropoff);

        if ($response->failed()) {
            throw new JourneyUnavailableException;
        }

        if (! $response->json('routes.0')) {
            throw new NoRoadJourneyException;
        }

        return JourneyData::fromArray([
            'metres' => (int) $response->json('routes.0.distanceMeters'),
            'seconds' => (int) round((float) rtrim((string) $response->json('routes.0.duration'), 's'), mode: PHP_ROUND_HALF_UP),
        ]);
    }

    /**
     * @throws JourneyUnavailableException when Google cannot be reached
     */
    private function computeRoutes(Point $pickup, Point $dropoff): Response
    {
        try {
            return Http::acceptJson()
                ->withHeaders([
                    'X-Goog-Api-Key' => $this->apiKey,
                    'X-Goog-FieldMask' => 'routes.distanceMeters,routes.duration',
                ])
                ->post(self::ComputeRoutesUrl, [
                    'origin' => $this->waypoint($pickup),
                    'destination' => $this->waypoint($dropoff),
                    'travelMode' => 'DRIVE',
                    'routingPreference' => 'TRAFFIC_UNAWARE',
                ]);
        } catch (ConnectionException $exception) {
            throw new JourneyUnavailableException($exception);
        }
    }

    /**
     * @return array{location: array{latLng: array{latitude: float, longitude: float}}}
     */
    private function waypoint(Point $point): array
    {
        return ['location' => ['latLng' => ['latitude' => $point->latitude, 'longitude' => $point->longitude]]];
    }
}

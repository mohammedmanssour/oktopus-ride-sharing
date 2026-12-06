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
 * The OSRM route service. It answers decimal metres and seconds for the fastest driving route.
 * NoRoute (no road joins the points) and NoSegment (a point is too far from any road) come with
 * HTTP 400; both, and an Ok answer with no route, mean that no road joins the points.
 */
class OsrmMapsProvider implements MapsProvider
{
    /**
     * @var list<string>
     */
    private const array NoRoadCodes = ['NoRoute', 'NoSegment'];

    public function __construct(private readonly string $baseUrl) {}

    public function journey(Point $pickup, Point $dropoff): JourneyData
    {
        $response = $this->route($pickup, $dropoff);

        if (in_array($response->json('code'), self::NoRoadCodes, true)) {
            throw new NoRoadJourneyException;
        }

        if ($response->failed() || $response->json('code') !== 'Ok') {
            throw new JourneyUnavailableException;
        }

        if (! $response->json('routes.0')) {
            throw new NoRoadJourneyException;
        }

        return JourneyData::fromArray([
            'metres' => (int) round((float) $response->json('routes.0.distance'), mode: PHP_ROUND_HALF_UP),
            'seconds' => (int) round((float) $response->json('routes.0.duration'), mode: PHP_ROUND_HALF_UP),
        ]);
    }

    /**
     * @throws JourneyUnavailableException when OSRM cannot be reached
     */
    private function route(Point $pickup, Point $dropoff): Response
    {
        $url = sprintf(
            '%s/route/v1/driving/%s;%s',
            rtrim($this->baseUrl, '/'),
            $this->coordinates($pickup),
            $this->coordinates($dropoff),
        );

        try {
            return Http::acceptJson()->get($url, ['overview' => 'false']);
        } catch (ConnectionException $exception) {
            throw new JourneyUnavailableException($exception);
        }
    }

    /**
     * OSRM takes longitude first. Fixed decimals keep a small value out of scientific notation.
     */
    private function coordinates(Point $point): string
    {
        return number_format($point->longitude, 7, '.', '').','.number_format($point->latitude, 7, '.', '');
    }
}

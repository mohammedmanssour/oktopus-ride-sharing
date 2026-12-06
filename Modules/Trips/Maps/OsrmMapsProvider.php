<?php

namespace Modules\Trips\Maps;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Modules\Shared\Support\Point;
use Modules\Trips\Contracts\MapsProvider;
use Modules\Trips\Data\JourneyData;
use Modules\Trips\Exceptions\JourneyUnavailableException;
use Modules\Trips\Exceptions\NoRoadJourneyException;
use Modules\Trips\Maps\Concerns\CallsMapsProvider;

/**
 * The OSRM route service. It answers decimal metres and seconds for the fastest driving route.
 * NoRoute (no road joins the points) and NoSegment (a point is too far from any road) come with
 * HTTP 400; both, and an Ok answer with no route, mean that no road joins the points. Any other code is
 * an unexpected answer.
 */
class OsrmMapsProvider implements MapsProvider
{
    use CallsMapsProvider;

    /**
     * @var list<string>
     */
    private const array NoRoadCodes = ['NoRoute', 'NoSegment'];

    public function __construct(
        private readonly string $baseUrl,
        private readonly int $timeoutSeconds,
        private readonly int $retries,
    ) {}

    public function journey(Point $pickup, Point $dropoff): JourneyData
    {
        $response = $this->route($pickup, $dropoff);

        if (in_array($response->json('code'), self::NoRoadCodes, true)) {
            throw new NoRoadJourneyException;
        }

        if ($response->serverError() || ($response->failed() && ! is_string($response->json('code')))) {
            throw $this->failedStatus($response);
        }

        if ($response->json('code') !== 'Ok') {
            throw $this->unexpectedAnswer($response);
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

        return $this->send(fn (PendingRequest $request): Response => $request->get($url, ['overview' => 'false']));
    }

    /**
     * OSRM takes longitude first. Fixed decimals keep a small value out of scientific notation.
     */
    private function coordinates(Point $point): string
    {
        return number_format($point->longitude, 7, '.', '').','.number_format($point->latitude, 7, '.', '');
    }
}

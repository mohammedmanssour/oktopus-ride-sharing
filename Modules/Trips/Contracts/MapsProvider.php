<?php

namespace Modules\Trips\Contracts;

use Modules\Shared\Support\Point;
use Modules\Trips\Data\JourneyData;
use Modules\Trips\Exceptions\JourneyUnavailableException;
use Modules\Trips\Exceptions\NoRoadJourneyException;

/**
 * A maps provider: an outside service that measures the journey between two points by road.
 * Configuration chooses the adapter (`trips.maps.provider`).
 */
interface MapsProvider
{
    /**
     * The road distance and the predicted duration from the pickup point to the drop-off point,
     * each rounded half-up to a whole number.
     *
     * @throws JourneyUnavailableException when the provider fails, does not answer in time, or answers something unexpected, after its retries
     * @throws NoRoadJourneyException when the provider answers that no road joins the points
     */
    public function journey(Point $pickup, Point $dropoff): JourneyData;
}

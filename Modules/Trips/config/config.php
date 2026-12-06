<?php

return [
    'maps' => [
        /*
         * The maps provider that measures a trip's journey: osrm, google or fake.
         * Its URL or key is in config/services.php.
         */
        'provider' => env('MAPS_PROVIDER', 'osrm'),

        /*
         * Seconds each attempt waits for the maps provider. With one retry the rider waits about twice this.
         */
        'timeout' => (int) env('MAPS_TIMEOUT', 2),

        /*
         * Attempts after the first, after a connection error or a server error. Then the trip request falls
         * back to the straight-line distance.
         */
        'retries' => (int) env('MAPS_RETRIES', 1),

        /*
         * Seconds a journey stays in the cache, keyed by the provider, the pickup and the drop-off. 0 turns the
         * cache off. The cache uses the default cache store.
         */
        'cache_seconds' => (int) env('MAPS_CACHE_SECONDS', 300),
    ],

    'matching' => [
        /*
         * A nearby driver is within this straight-line distance of the trip's pickup point, in metres.
         */
        'radius_metres' => (int) env('TRIPS_MATCHING_RADIUS_METRES', 2000),

        /*
         * Seconds after a trip request during which the app keeps searching for nearby drivers and notifying
         * them. When the time is over and no driver accepted, the app cancels the trip.
         */
        'search_seconds' => (int) env('TRIPS_MATCHING_SEARCH_SECONDS', 300),

        /*
         * Seconds between two tries of the nearby-driver search.
         */
        'search_retry_seconds' => (int) env('TRIPS_MATCHING_SEARCH_RETRY_SECONDS', 30),
    ],
];

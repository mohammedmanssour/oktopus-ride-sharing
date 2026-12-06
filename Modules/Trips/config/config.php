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
    ],
];

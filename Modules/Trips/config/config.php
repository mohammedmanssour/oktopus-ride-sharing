<?php

return [
    'maps' => [
        /*
         * The maps provider that measures a trip's journey: osrm, google or fake.
         * Its URL or key is in config/services.php.
         */
        'provider' => env('MAPS_PROVIDER', 'osrm'),
    ],
];

<?php

return [
    'payments' => [
        /*
         * The payment provider that keeps riders' cards: stripe or fake.
         * Stripe's keys and webhook secret are in Cashier's configuration (config/cashier.php).
         */
        'provider' => env('PAYMENT_PROVIDER', 'stripe'),

        /*
         * Seconds each call to the payment provider may take. There is no retry: a failure gives 503.
         */
        'timeout' => (int) env('PAYMENT_TIMEOUT', 5),
    ],
];

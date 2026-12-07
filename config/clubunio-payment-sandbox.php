<?php

return [
    'enabled' => (bool) env('CLUBUNIO_PAYMENT_SANDBOX_ENABLED', false),
    'deployment' => env('CLUBUNIO_PAYMENT_SANDBOX_DEPLOYMENT', ''),
    'providers' => ['stripe', 'sumup', 'saferpay'],
];

<?php

return [
    // No date-triggered activation: the operator must explicitly release delivery.
    'enabled' => env('CLUBUNIO_MESSAGE_DELIVERY_ENABLED', false),
    'not_before' => '2026-12-10T00:00:00+01:00',
];

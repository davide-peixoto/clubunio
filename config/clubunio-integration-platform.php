<?php
return [
    // General platform availability is independent from simulated payment tools.
    'enabled' => (bool) env('CLUBUNIO_INTEGRATION_PLATFORM_ENABLED', false),
    'development' => (bool) env('CLUBUNIO_INTEGRATION_PLATFORM_DEVELOPMENT', false),
];

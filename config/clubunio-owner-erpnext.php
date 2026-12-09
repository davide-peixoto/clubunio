<?php

return [
    'enabled' => (bool) env('CLUBUNIO_OWNER_ERPNEXT_ENABLED', false),
    'origin' => env('CLUBUNIO_OWNER_ERPNEXT_ORIGIN', 'https://erp.clubunio.com'),
    'namespace' => env('CLUBUNIO_OWNER_ERPNEXT_NAMESPACE'),
    'api_key' => env('CLUBUNIO_OWNER_ERPNEXT_API_KEY'),
    'api_secret' => env('CLUBUNIO_OWNER_ERPNEXT_API_SECRET'),
    'customer_group' => env('CLUBUNIO_OWNER_ERPNEXT_CUSTOMER_GROUP', 'Commercial'),
    'territory' => env('CLUBUNIO_OWNER_ERPNEXT_TERRITORY', 'Switzerland'),
    'timezone' => env('CLUBUNIO_OWNER_ERPNEXT_TIMEZONE', 'Europe/Zurich'),
    'platform_origin' => env('CLUBUNIO_OWNER_PLATFORM_ORIGIN', 'https://app.clubunio.com'),
];

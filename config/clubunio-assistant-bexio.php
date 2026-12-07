<?php

$companies = json_decode((string) env('CLUBUNIO_ASSISTANT_BEXIO_PRODUCTION_COMPANIES', '{}'), true);

return [
    'production_enabled' => env('CLUBUNIO_ASSISTANT_BEXIO_PRODUCTION_ENABLED', false),
    // Installed only by a reviewed release: tenant ID => connection and company-profile hashes.
    'production_companies' => is_array($companies) ? $companies : [],
];

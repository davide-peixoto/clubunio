<?php

return [
    // Activate only after migration and downstream capability acceptance.
    'enabled' => env('CLUBUNIO_REPRESENTATIVES_ENABLED', false),
    'tenant_ids' => array_values(array_filter(array_map('intval', explode(',', (string) env('CLUBUNIO_REPRESENTATIVES_TENANT_IDS', ''))), fn (int $id) => $id > 0)),
];

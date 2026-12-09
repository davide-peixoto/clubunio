<?php

// Integration/acceptance is explicit and tenant-specific; no existing club is enabled.
return [
    'enabled' => (bool) env('CLUBUNIO_TEAM_MATERIAL_ENABLED', false),
    'tenant_ids' => array_values(array_filter(array_map('intval', explode(',', (string) env('CLUBUNIO_TEAM_MATERIAL_TENANTS', ''))), fn ($id) => $id > 0)),
];

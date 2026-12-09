<?php

return [
    'enabled' => (bool) env('CLUBUNIO_EVENT_ELIGIBILITY_ENABLED', false),
    'tenant_ids' => array_values(array_filter(array_map('intval', explode(',', (string) env('CLUBUNIO_EVENT_ELIGIBILITY_TENANTS', ''))), fn ($id) => $id > 0)),
];

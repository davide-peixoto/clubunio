<?php

return [
    // Enable only after the owner migration and delegated-identity acceptance.
    'enabled' => (bool) env('CLUBUNIO_AUTOMATIC_PLANNING_ENABLED', false),
    'tenant_ids' => array_values(array_unique(array_map('intval', array_filter(
        array_map('trim', explode(',', (string) env('CLUBUNIO_AUTOMATIC_PLANNING_TENANT_IDS', ''))),
        fn ($id) => strlen($id) <= 18 && preg_match('/^[1-9][0-9]*$/D', $id),
    )))),
    'horizon_days' => 56,
    'batch_days' => 14,
    'max_candidates' => 1000,
    'match_duration_minutes' => 120,
];

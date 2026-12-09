<?php

return [
    'enabled' => filter_var(env('CLUBUNIO_CONTRIBUTION_ADJUSTMENTS_ENABLED', false), FILTER_VALIDATE_BOOLEAN),
    'tenant_ids' => array_values(array_filter(array_map(
        static fn (string $id): ?int => preg_match('/^[1-9][0-9]{0,8}$/D', trim($id)) ? (int) trim($id) : null,
        explode(',', (string) env('CLUBUNIO_CONTRIBUTION_ADJUSTMENTS_TENANT_IDS', '')),
    ), static fn (?int $id): bool => $id !== null)),
    'sandbox_only' => true,
    'inspection_seconds' => 300,
];

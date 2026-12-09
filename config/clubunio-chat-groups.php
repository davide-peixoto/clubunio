<?php

return [
    // Explicit local/instance opt-in after owner migration and acceptance.
    'enabled' => (bool) env('CLUBUNIO_CHAT_GROUPS_ENABLED', false),
    'tenant_ids' => array_values(array_filter(array_map('intval', explode(',', (string) env('CLUBUNIO_CHAT_GROUPS_TENANT_IDS', ''))), fn ($id) => $id > 0)),
];

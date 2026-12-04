<?php

return [
    'enabled' => env('CLUBUNIO_REGISTRATION_ONBOARDING_ENABLED', false),
    'tenant_ids' => array_values(array_filter(array_map('intval', explode(',', env('CLUBUNIO_REGISTRATION_ONBOARDING_TENANT_IDS', ''))))),
    'origin' => env('CLUBUNIO_REGISTRATION_ONBOARDING_ORIGIN', env('CLUBUNIO_VEREIN_OIDC_ORIGIN')),
    'client' => env('CLUBUNIO_REGISTRATION_ONBOARDING_CLIENT', env('CLUBUNIO_VEREIN_OIDC_CLIENT')),
    // Outside production, identity/setup mail may reach explicitly named test mailboxes only.
    'test_recipients' => array_values(array_filter(array_map(fn ($value) => strtolower(trim($value)), explode(',', env('CLUBUNIO_REGISTRATION_ONBOARDING_TEST_RECIPIENTS', ''))))),
];

<?php

return [
    'app_return_scheme' => env('CLUBUNIO_REGISTRATION_APP_RETURN_SCHEME', 'com-my-clubunio-core-event'),
    'app_return_domains' => (array) json_decode((string) env('CLUBUNIO_REGISTRATION_APP_RETURN_DOMAINS', '{}'), true),
    'enabled' => env('CLUBUNIO_REGISTRATION_ONBOARDING_ENABLED', false),
    'send_enabled' => env('CLUBUNIO_REGISTRATION_ONBOARDING_SEND_ENABLED', false),
    'test_only' => env('CLUBUNIO_REGISTRATION_ONBOARDING_TEST_ONLY', true),
    'messages_enabled' => env('CLUBUNIO_REGISTRATION_MESSAGES_ENABLED', true),
    'tenant_ids' => array_values(array_filter(array_map('intval', explode(',', env('CLUBUNIO_REGISTRATION_ONBOARDING_TENANT_IDS', ''))))),
    'origin' => env('CLUBUNIO_REGISTRATION_ONBOARDING_ORIGIN', env('CLUBUNIO_VEREIN_OIDC_ORIGIN')),
    'client' => env('CLUBUNIO_REGISTRATION_ONBOARDING_CLIENT', env('CLUBUNIO_VEREIN_OIDC_CLIENT')),
    // Outside production, identity/setup mail may reach explicitly named test mailboxes only.
    'test_recipients' => array_values(array_filter(array_map(fn ($value) => strtolower(trim($value)), explode(',', env('CLUBUNIO_REGISTRATION_ONBOARDING_TEST_RECIPIENTS', ''))))),
];

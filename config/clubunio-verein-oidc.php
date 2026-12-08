<?php

return [
    'enabled' => (bool) env('CLUBUNIO_VEREIN_OIDC_ENABLED', false),
    'only' => (bool) env('CLUBUNIO_KEYCLOAK_ONLY', false),
    'invites_enabled' => (bool) env('CLUBUNIO_VEREIN_OIDC_INVITES_ENABLED', false),
    'mobile_enabled' => (bool) env('CLUBUNIO_VEREIN_OIDC_MOBILE_ENABLED', false),
    'automatic_identity_tenant_ids' => array_values(array_filter(array_map('intval', explode(',', (string) env('CLUBUNIO_AUTOMATIC_IDENTITY_TENANT_IDS', ''))), fn ($id) => $id > 0)),
    'mobile_mfa_acr' => env('CLUBUNIO_VEREIN_OIDC_MOBILE_MFA_ACR'),
    'web_mfa_acr' => env('CLUBUNIO_VEREIN_OIDC_WEB_MFA_ACR'),
    'legacy_allowed' => (bool) env('CLUBUNIO_VEREIN_OIDC_LEGACY_ALLOWED', true),
    'emergency' => [
        'accounts' => env('CLUBUNIO_EMERGENCY_PASSWORD_ACCOUNTS', ''),
        'from' => env('CLUBUNIO_EMERGENCY_PASSWORD_FROM'),
        'until' => env('CLUBUNIO_EMERGENCY_PASSWORD_UNTIL'),
        'incident' => env('CLUBUNIO_EMERGENCY_PASSWORD_INCIDENT'),
    ],
    'issuer' => 'https://auth.clubunio.com/realms/clubunio',
    'origin' => env('CLUBUNIO_VEREIN_OIDC_ORIGIN'),
    'client' => env('CLUBUNIO_VEREIN_OIDC_CLIENT'),
    'secret' => env('CLUBUNIO_VEREIN_OIDC_SECRET'),
    'subjects' => json_decode((string) env('CLUBUNIO_VEREIN_OIDC_SUBJECTS', '{}'), true),
    'domains' => json_decode((string) env('CLUBUNIO_VEREIN_OIDC_DOMAINS', '{}'), true),
];

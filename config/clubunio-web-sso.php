<?php

return [
    // Enable only together with a tested Keycloak cookie/step-up flow.
    'enabled' => (bool) env('CLUBUNIO_WEB_SSO_ENABLED', false),
    // Requires a reviewed Keycloak user-session-note mapper, never a user attribute.
    'social_login_enabled' => (bool) env('CLUBUNIO_WEB_SOCIAL_LOGIN_ENABLED', false),
    'social_login_clients' => array_values(array_filter(array_map('trim', explode(',', (string) env('CLUBUNIO_WEB_SOCIAL_LOGIN_CLIENTS', ''))))),
];

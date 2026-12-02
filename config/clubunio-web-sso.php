<?php

return [
    // Enable only together with a tested Keycloak cookie/step-up flow.
    'enabled' => (bool) env('CLUBUNIO_WEB_SSO_ENABLED', false),
];

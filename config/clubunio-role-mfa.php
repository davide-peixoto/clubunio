<?php

return [
    // Enable only after the target identity client's step-up flow is verified.
    'enabled' => (bool) env('CLUBUNIO_ROLE_MFA_ENABLED', false),
];

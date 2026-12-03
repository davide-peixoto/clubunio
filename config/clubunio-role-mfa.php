<?php

return [
    // Enable only after the target identity client's step-up flow is verified.
    'enabled' => (bool) env('CLUBUNIO_ROLE_MFA_ENABLED', false),
    // Pinned identities only; the service additionally enforces DEV and sole demo-club membership.
    'store_review_exceptions' => json_decode((string) env('CLUBUNIO_ROLE_MFA_STORE_REVIEW_EXCEPTIONS', '[]'), true),
];

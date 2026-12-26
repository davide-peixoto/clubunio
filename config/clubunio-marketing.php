<?php

return [
    'crm_enabled' => env('CLUBUNIO_MARKETING_CRM_ENABLED', false),
    'crm_outbox' => env('CLUBUNIO_MARKETING_CRM_OUTBOX', '/var/lib/clubunio-website-crm'),
    'mail_enabled' => env('CLUBUNIO_MARKETING_MAIL_ENABLED', false),
    'mail_from' => env('CLUBUNIO_MARKETING_MAIL_FROM'),
    'contact' => 'info@clubunio.com',
    // Public enquiry bands only. Prices belong to the private business plan.
    // These bands do not change contracted licences, provisioning or billing.
    'plans' => [
        ['key' => 'start', 'members' => 50],
        ['key' => 'verein', 'members' => 150],
        ['key' => 'club', 'members' => 500],
        ['key' => 'large', 'members' => 1000],
    ],
];

<?php

return [
    // Explicit per-instance operator configuration; no DEV credentials are copied.
    'instance' => env('CLUBUNIO_PROVISIONING_INSTANCE', 'dev'),
    'probes_enabled' => (bool) env('CLUBUNIO_PROVISIONING_PROBES', false),
    'mutations_enabled' => (bool) env('CLUBUNIO_PROVISIONING_MUTATIONS', false),
    'cname_target' => env('CLUBUNIO_PROVISIONING_CNAME_TARGET'),
    'cloudflare' => [
        'token' => env('CLUBUNIO_CLOUDFLARE_TOKEN'),
        // [{"suffix":"example.org","zone_id":"32hex","tenant_ids":[123]}]
        'zones' => json_decode((string) env('CLUBUNIO_CLOUDFLARE_ZONES', '[]'), true),
    ],
    'hosting' => env('CLUBUNIO_DOMAIN_HOSTING', 'unconfigured'),
    'runcloud' => [
        'key' => env('CLUBUNIO_RUNCLOUD_KEY'), 'secret' => env('CLUBUNIO_RUNCLOUD_SECRET'),
        'server_id' => env('CLUBUNIO_RUNCLOUD_SERVER_ID'), 'webapp_id' => env('CLUBUNIO_RUNCLOUD_WEBAPP_ID'),
        'advanced_ssl' => (bool) env('CLUBUNIO_RUNCLOUD_ADVANCED_SSL', false),
        'certificate_environment' => env('CLUBUNIO_DOMAIN_CERTIFICATE_ENVIRONMENT', 'staging'),
    ],
    'npm' => [
        'endpoint' => env('CLUBUNIO_NPM_ENDPOINT'), 'token' => env('CLUBUNIO_NPM_TOKEN'),
        'allowed_endpoints' => json_decode((string) env('CLUBUNIO_NPM_ALLOWED_ENDPOINTS', '[]'), true),
        'allow_private_http' => (bool) env('CLUBUNIO_NPM_PRIVATE_HTTP', false),
        'upstream_host' => env('CLUBUNIO_NPM_UPSTREAM_HOST'), 'upstream_port' => (int) env('CLUBUNIO_NPM_UPSTREAM_PORT', 0),
        'certificate_requests_enabled' => (bool) env('CLUBUNIO_NPM_CERTIFICATES', false),
    ],
    'companion' => [
        // Optional root-owned companion receipts. Never execute web-supplied commands.
        'receipt_dir' => env('CLUBUNIO_DOMAIN_RECEIPT_DIR'),
        'public_key' => env('CLUBUNIO_DOMAIN_RECEIPT_PUBLIC_KEY'),
        'binding_target' => env('CLUBUNIO_DOMAIN_BINDING_TARGET'),
    ],
];

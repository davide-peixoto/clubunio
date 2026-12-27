<?php

return [
    'enabled' => env('CLUBUNIO_WEBSITE_EMBEDS_ENABLED', false),
    // Public widget IDs bind one tenant, one feed and approved frame origins.
    'publications' => json_decode((string) env('CLUBUNIO_WEBSITE_EMBED_PUBLICATIONS', '{}'), true),
];

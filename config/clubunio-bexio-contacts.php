<?php

return [
    'enabled' => env('BEXIO_CONTACT_SYNC_ENABLED', true),
    // Explicit activation follows the isolated provider acceptance, never migration alone.
    'allow_writes' => env('BEXIO_CONTACT_SYNC_ALLOW_WRITES', false),
    'automatic' => env('BEXIO_CONTACT_SYNC_AUTOMATIC', false),
];

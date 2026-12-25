<?php

return [
    'invoice_mail_test_enabled' => (bool) env('CLUBUNIO_STAGE_ERPNEXT_MAIL_TEST_ENABLED', false),
    'enabled' => (bool) env('CLUBUNIO_STAGE_ERPNEXT_PILOT_ENABLED', false),
    'authorization_hash' => env('CLUBUNIO_STAGE_ERPNEXT_PILOT_AUTHORIZATION_HASH'),
];

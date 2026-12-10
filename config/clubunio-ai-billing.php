<?php

return [
    // No assumed selling tariff, FX rate, or automatic invoice transmission.
    'erpnext_drafts_enabled' => (bool) env('CLUBUNIO_AI_ERPNEXT_DRAFTS_ENABLED', false),
    'erpnext_company' => env('CLUBUNIO_AI_ERPNEXT_COMPANY'),
    'erpnext_item_code' => env('CLUBUNIO_AI_ERPNEXT_ITEM_CODE'),
];

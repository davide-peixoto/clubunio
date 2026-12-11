<?php

return [
    'default_markup_bps' => 20000, // 200% surcharge means cost x 3; versioned per-club tariffs override it.
    // No assumed selling tariff, FX rate, or automatic invoice transmission.
    'erpnext_drafts_enabled' => (bool) env('CLUBUNIO_AI_ERPNEXT_DRAFTS_ENABLED', false),
    'erpnext_company' => env('CLUBUNIO_AI_ERPNEXT_COMPANY'),
    'erpnext_item_code' => env('CLUBUNIO_AI_ERPNEXT_ITEM_CODE'),
];

<?php

return [
    'enabled' => env('CLUBUNIO_ERPNEXT_ENABLED', false),
    'origin' => env('CLUBUNIO_ERPNEXT_ORIGIN'),
    'namespace' => env('CLUBUNIO_ERPNEXT_NAMESPACE'),
    'qrr_enabled' => env('CLUBUNIO_ERPNEXT_QRR_ENABLED', false),
    'smtp_sink_enabled' => env('CLUBUNIO_ERPNEXT_SMTP_SINK_ENABLED', false),
    'smtp_sink_port' => env('CLUBUNIO_ERPNEXT_SMTP_SINK_PORT', 1025),
];

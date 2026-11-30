<?php

return [
    'allow_reads' => env('BEXIO_INVOICE_IMPORT_ALLOW_READS', false),
    'automatic' => env('BEXIO_INVOICE_IMPORT_AUTOMATIC', false),
    'page_size' => env('BEXIO_INVOICE_IMPORT_PAGE_SIZE', 10),
];

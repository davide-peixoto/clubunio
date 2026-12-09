<?php
return [
    // Public, explicitly published releases only. Keep empty until a real store/test URL is available.
    'entries'=>json_decode((string)env('CLUBUNIO_MOBILE_RELEASES_JSON','[]'),true) ?: [],
];

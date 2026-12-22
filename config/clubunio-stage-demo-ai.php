<?php

// Disabled by default. Stage operators may explicitly reference an existing project
// for the synthetic marketing demo's expense OCR only; never copied credentials.
return ['enabled' => (bool) env('CLUBUNIO_STAGE_DEMO_AI_ENABLED', false),
    'source_slug' => env('CLUBUNIO_STAGE_DEMO_AI_SOURCE_SLUG')];

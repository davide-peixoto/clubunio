<?php

return ['enabled' => (bool) env('CLUBUNIO_TENANT_AI_ENABLED', false),
    'emergency_stop' => (bool) env('CLUBUNIO_AI_EMERGENCY_STOP', false)];

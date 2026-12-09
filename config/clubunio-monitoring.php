<?php

$environment = env('CLUBUNIO_MONITORING_ENVIRONMENT', 'dev');

return [
    'enabled'=>(bool)env('CLUBUNIO_MONITORING_ENABLED',false),
    'environment'=>$environment,
    'local_source'=>env('CLUBUNIO_MONITORING_LOCAL_SOURCE',$environment.'-local'),
    'database'=>env('CLUBUNIO_MONITORING_DATABASE','clubunio_'.$environment),
    'interval_seconds'=>60,'stale_seconds'=>180,'open_after'=>3,'resolve_after'=>2,
    'retention_days'=>30,
    'fpm_status_url'=>env('CLUBUNIO_MONITORING_FPM_STATUS_URL'),
    'disk_path'=>base_path(),
    'sources'=>[
        'dev-local'=>['environment'=>'dev','kind'=>'local','enabled'=>$environment==='dev'],
        'dev-public'=>['environment'=>'dev','kind'=>'external','enabled'=>(bool)env('CLUBUNIO_MONITORING_DEV_EXTERNAL_ENABLED',false),'secret'=>env('CLUBUNIO_MONITORING_DEV_EXTERNAL_SECRET')],
        'stage-local'=>['environment'=>'stage','kind'=>'local','enabled'=>$environment==='stage'],
        'stage-public'=>['environment'=>'stage','kind'=>'external','enabled'=>false,'secret'=>env('CLUBUNIO_MONITORING_STAGE_EXTERNAL_SECRET')],
        'prod-local'=>['environment'=>'prod','kind'=>'local','enabled'=>$environment==='prod'],
        'prod-public'=>['environment'=>'prod','kind'=>'external','enabled'=>false,'secret'=>env('CLUBUNIO_MONITORING_PROD_EXTERNAL_SECRET')],
    ],
    // Thresholds are operator configuration; never supplied by an ingest request.
    'thresholds'=>[
        'cpu_percent'=>90,'memory_percent'=>90,'disk_percent'=>90,
        'db_latency_ms'=>500,'queue_support_depth'=>100,'queue_push_depth'=>500,
        'fpm_listen_queue'=>5,
    ],
];

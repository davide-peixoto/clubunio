<?php
require dirname(__DIR__).'/deploy/prepare-provider-credentials-prod.php';
$cases=['BEXIO_CLIENT_SECRET'=>true,'BEXIO_REFRESH_TOKEN'=>true,'SFV_APPLICATION_PASS'=>true,'OPENAI_API_KEY'=>true,'INSTAGRAM_ACCESS_TOKEN'=>true,'META_APP_SECRET'=>true,'IglooEmergCode_1'=>true,'FCM_SERVICE_ACCOUNT_JSON'=>true,'BEXIO_ACTIVE'=>false,'FCM_ACTIVE'=>false,'SFV_SYNC_ACTIVE'=>false,'BEXIO_CRON_TOKEN'=>false,'OPENAI_EXPENSE_SUGGEST_ENABLED'=>false,'CRON_HUB_TOKEN'=>false,'N8N_API_KEY'=>false,'MaintenanceMode'=>false];
foreach($cases as $key=>$expected)if(selectedProviderKey($key)!==$expected)throw new RuntimeException('Incorrect credential scope: '.$key);
echo count($cases)." credential/activation scope checks passed.\n";

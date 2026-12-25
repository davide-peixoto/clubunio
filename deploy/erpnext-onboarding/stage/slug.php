<?php
if (PHP_SAPI!=='cli') exit(2);
require 'vendor/autoload.php';
$app=require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$db=Illuminate\Support\Facades\DB::connection('clubunio');
if (!$app->environment('staging') || config('app.url')!=='https://stage.clubunio.com' || $db->getDatabaseName()!=='clubunio_stage'||$db->selectOne('select current_database() as db')->db!=='clubunio_stage')exit(2);

if (!ctype_digit($argv[1]??'') || (int)$argv[1]<=253) exit(3);
echo App\ClubUnio\Models\Tenant::findOrFail((int)$argv[1])->slug;

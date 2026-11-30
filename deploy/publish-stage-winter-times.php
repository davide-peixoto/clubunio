<?php
// Explicitly approved one-off data change, no schema migration or import.
if (PHP_SAPI !== 'cli' || !in_array($argv[1] ?? '', ['--preview', '--apply'], true)) exit(1);
chdir('/home/runcloud/webapps/ClubUnioStage');
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$db = Illuminate\Support\Facades\DB::connection('clubunio');
if ($db->getDatabaseName() !== 'clubunio_stage' || config('app.url') !== 'https://stage.clubunio.com') throw new LogicException('Stage only');
$tenant = App\ClubUnio\Models\Tenant::where('id',3)->where('slug','sv-sissach-refresh')->sole();
$value = Illuminate\Support\Facades\Crypt::decryptString(App\ClubUnio\Models\Setting::where('tenant_id',3)->where('area','general')->where('key','SaisonID')->sole()->encrypted_value);
$season = App\ClubUnio\Models\Season::where('tenant_id',3)->where('legacy_id',$value)->where('active',true)->sole();
$period = app(App\ClubUnio\Services\ActiveTrainingPlan::class)->period($tenant);
if ($period?->name !== 'Winter') throw new LogicException('Winter must still be selected');
$query = App\ClubUnio\Models\TrainingSlot::where('tenant_id',3)->where('period_id',$period->id)->where('active',true)->where('website_visible',false)
    ->whereHas('teamSeason', fn($q)=>$q->where('tenant_id',3)->where('season_id',$season->id)->where('active',true)
        ->whereHas('team',fn($q)=>$q->where('tenant_id',3)->where('active',true)));
$db->beginTransaction();
try {
    $rows = $query->orderBy('id')->lockForUpdate()->get(['id','team_season_id','period_id','website_visible','updated_at']);
    echo json_encode(['mode'=>$argv[1],'tenant'=>3,'season'=>$season->id,'period'=>$period->id,'count'=>$rows->count()])."\n";
    if ($argv[1] === '--preview') { $db->rollBack(); exit; }
    if (!$rows->count() || $rows->count() > 100) throw new LogicException('Unexpected publication size');
    $backup = '/root/clubunio-releases/website-winter-publication-20261130.json';
    $handle = fopen($backup,'x');
    if (!$handle) throw new RuntimeException('Backup already exists or cannot be created');
    chmod($backup,0600);
    $json = json_encode(['tenant'=>3,'season'=>$season->id,'period'=>$period->id,'before'=>$rows->toArray()],JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT);
    if (fwrite($handle,$json) !== strlen($json)) throw new RuntimeException('Incomplete backup');
    fclose($handle);
    $changed = (clone $query)->whereIn('id',$rows->pluck('id'))->update(['website_visible'=>true]);
    if ($changed !== $rows->count()) throw new RuntimeException('Publication set changed');
    $db->commit();
    echo "Published $changed current-season Winter slots; exact prior values backed up.\n";
} catch (Throwable $error) { $db->rollBack(); throw $error; }

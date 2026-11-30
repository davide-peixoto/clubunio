<?php
if (PHP_SAPI !== 'cli') exit(1);
chdir('/home/runcloud/webapps/ClubUnioStage');
require 'vendor/autoload.php';
$app=require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$db=Illuminate\Support\Facades\DB::connection('clubunio');
if ($db->getDatabaseName()!=='clubunio_stage' || config('app.url')!=='https://stage.clubunio.com') throw new LogicException('Stage only');
$tenant=App\ClubUnio\Models\Tenant::where('slug','sv-sissach-refresh')->sole();
if ($tenant->id!==3) throw new LogicException('Tenant');
$actor=App\ClubUnio\Models\Account::where('username','davide.peixoto@svsissach.ch')->sole();
$service=app(App\ClubUnio\Api\ApiTokenService::class);
if (!$service->isAdmin($actor,$tenant)) throw new LogicException('Admin');
$db->transaction(function() use($tenant,$actor,$service) {
    $i=App\ClubUnio\Models\ApiIntegration::where('tenant_id',3)->where('name','SVS www2 Stage website')->where('active',true)->lockForUpdate()->findOrFail(5);
    $t=App\ClubUnio\Models\ApiAccessToken::where('tokenable_id',5)->where('tokenable_type',App\ClubUnio\Models\ApiIntegration::class)->whereNull('revoked_at')->where('expires_at','>',now())->lockForUpdate()->findOrFail(5);
    $p=App\ClubUnio\Models\AccessProfile::where('tenant_id',3)->where('active',true)->lockForUpdate()->findOrFail($i->access_profile_id);
    $scope='website:organisation:read';
    if (in_array($scope,$i->scopes,true) || in_array($scope,$t->abilities,true)) throw new LogicException('Already enabled; inspect instead');
    $before=['integration_id'=>$i->id,'token_id'=>$t->id,'profile_id'=>$p->id,'scopes'=>$i->scopes,'abilities'=>$t->abilities,'profile'=>$p->only(['permissions','revision'])];
    $file='/root/clubunio-releases/website-organisation-access-before.json';
    $h=fopen($file,'x'); if (!$h) throw new RuntimeException('Backup exists');
    chmod($file,0600); fwrite($h,json_encode($before,JSON_THROW_ON_ERROR)); fclose($h);
    app(App\ClubUnio\Services\AccessProfileService::class)->save($actor,$tenant,$p->id,[
      'name'=>$p->name,'description'=>$p->description,'active'=>true,'revision'=>$p->revision,
      'permissions'=>array_values(array_unique([...$p->permissions,'catalogs.view'])),
      'reason'=>'Owner approved minimal www2 website organisation feed; no generic member access.',
    ]);
    $i->forceFill(['scopes'=>[...$i->scopes,$scope]])->save();
    $t->forceFill(['abilities'=>[...$t->abilities,$scope]])->save();
    $service->audit($tenant,$i->id,$actor->id,$t->id,'website.organisation.enabled');
});
echo "Stage www2 integration extended; expiry and all human roles unchanged.\n";

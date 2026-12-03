<?php
// Real native app-role regression checks; synthetic rows only, always rolled back.
if (PHP_SAPI !== 'cli' || !in_array($argv[2] ?? '', ['dev','stage','prod'], true)) exit(2);
$root=realpath($argv[1] ?? '');$env=$argv[2];
if (!$root || !is_file($root.'/bootstrap/app.php')) exit(2);
require $root.'/vendor/autoload.php';$app=require $root.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use App\ClubUnio\Models\{Account,Invoice,Tenant};
use App\ClubUnio\Resources\{MessageTemplateResource,SettingResource};
use App\ClubUnio\Resources\InvoiceResource\Pages\ViewInvoice;
use App\ClubUnio\Services\BexioInvoiceImportWorkService;
use Illuminate\Support\Facades\{DB,Http,Mail,Notification,Queue};
use Filament\Facades\Filament;
$db=DB::connection('clubunio');
if ($db->getDriverName()!=='pgsql' || $db->getDatabaseName()!=='clubunio_'.$env
    || $db->selectOne('SELECT current_user AS name')->name!=='clubunio_'.$env.'_app') exit(2);
Http::preventStrayRequests();Mail::fake();Notification::fake();Queue::fake();config(['cache.default'=>'array']);
$checks=[];$failed=false;$ok=function($condition,$name)use(&$checks){if(!$condition)throw new LogicException($name);$checks[]=$name;};
$table=fn($name)=>$db->table('clubunio.'.$name);$db->beginTransaction();
try {
    $tenant=Tenant::create(['slug'=>'regression-qa-'.bin2hex(random_bytes(6)),'name'=>'Synthetic regression QA']);
    $actor=new Account;$actor->forceFill(['username'=>bin2hex(random_bytes(12)).'@example.invalid','display_name'=>'Synthetic administrator','active'=>true,'api_only'=>false,'password'=>bcrypt(bin2hex(random_bytes(12)))])->save();
    $table('tenant_accounts')->insert(['tenant_id'=>$tenant->id,'account_id'=>$actor->id,'role'=>'admin']);
    config(['clubunio-representatives.enabled'=>true,'clubunio-representatives.tenant_ids'=>[$tenant->id]]);
    $service=app(\App\ClubUnio\Services\MemberBillingRecipientService::class);
    foreach (['de','en'] as $locale) {
        app()->setLocale($locale);
        foreach (['2018-01-01','1990-01-01',null] as $birth) {
            $m=new \App\ClubUnio\Models\Member;$m->forceFill(['tenant_id'=>$tenant->id,'first_name'=>'Synthetic','last_name'=>'Self recipient','birth_date'=>$birth,'email'=>'synthetic@example.invalid'])->save();
            $ok(array_key_exists('self',$service->options($m)),$locale.'_self_option_'.($birth??'unknown'));
            $ok($service->selection($m)==='self',$locale.'_empty_defaults_self_'.($birth??'unknown'));
            $ok($service->validateIntake($tenant,['birth_date'=>$birth,'email'=>'synthetic@example.invalid','billing_recipient_key'=>''],[])==='self',$locale.'_intake_default_'.($birth??'unknown'));
            $m=$service->save($actor,$tenant,$m->id,['billing_recipient_key'=>'self','version'=>$service->version($m)]);
            $ok($service->identity($m)['email']==='synthetic@example.invalid',$locale.'_self_delivery_'.($birth??'unknown'));
        }
    }
    $ok(Http::recorded()->isEmpty(),'zero_provider_http');
} catch(Throwable $e) {
    $failed=true;fwrite(STDERR,json_encode(['type'=>$e::class,'line'=>$e->getLine(),'check'=>$e instanceof LogicException?$e->getMessage():null]).PHP_EOL);
} finally {while($db->transactionLevel())$db->rollBack();}
echo json_encode(['target'=>$env,'checks'=>count($checks),'failed'=>$failed,'rollback'=>true,'outbound'=>0]).PHP_EOL;exit($failed?1:0);

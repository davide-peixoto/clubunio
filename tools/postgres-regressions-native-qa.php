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
    $other=Tenant::create(['slug'=>'regression-other-'.bin2hex(random_bytes(6)),'name'=>'Synthetic foreign QA']);
    $actor=new Account;$actor->forceFill(['username'=>bin2hex(random_bytes(12)).'@example.invalid','display_name'=>'Synthetic administrator','active'=>true,'api_only'=>false,'password'=>bcrypt(bin2hex(random_bytes(12)))])->save();
    $table('tenant_accounts')->insert(['tenant_id'=>$tenant->id,'account_id'=>$actor->id,'role'=>'admin']);
    Filament::setCurrentPanel(Filament::getPanel('clubunio'));Filament::auth()->setUser($actor);Filament::setTenant($tenant);
    foreach ([$tenant,$other] as $t) $table('message_templates')->insert(['tenant_id'=>$t->id,'event_key'=>'qa.resource.scope','channel'=>'push','locale'=>'de-CH','title'=>'Synthetic','body'=>'Synthetic']);
    $ok(MessageTemplateResource::getEloquentQuery()->where('event_key','qa.resource.scope')->pluck('tenant_id')->all()===[$tenant->id],'template_query_reads_without_setting_columns_and_is_tenant_scoped');
    foreach (['general','mail','erpnext'] as $area) $table('tenant_settings')->insert(['tenant_id'=>$tenant->id,'area'=>$area,'key'=>'qa_scope','label'=>'Synthetic','value_type'=>'string','encrypted_value'=>encrypt('Synthetic')]);
    $ok(SettingResource::getEloquentQuery()->where('key','qa_scope')->pluck('area')->all()===['general'],'setting_query_still_hides_mail_and_erp');
    $member=$table('members')->insertGetId(['tenant_id'=>$tenant->id,'first_name'=>'Synthetic','last_name'=>'Invoice holder']);
    $status=$table('invoice_workflow_statuses')->insertGetId(['tenant_id'=>$tenant->id,'code'=>'cancelled','name'=>'Synthetic cancelled']);
    $invoice=new Invoice;$invoice->forceFill(['tenant_id'=>$tenant->id,'member_id'=>$member,'workflow_status_id'=>$status,'active'=>false])->save();
    $work=app(BexioInvoiceImportWorkService::class);
    $ok(!$work->providerOwned($actor,$tenant,$invoice->id),'archived_local_invoice_ownership_can_be_checked');
    try {$work->providerOwned($actor,$other,$invoice->id);$ok(false,'foreign_invoice_denied');}
    catch (Illuminate\Database\Eloquent\ModelNotFoundException) {$ok(true,'foreign_invoice_denied');}
    $page=new ViewInvoice;$page->record=$invoice;
    $ok((new ReflectionMethod(ViewInvoice::class,'importSource'))->invoke($page)===null,'archived_dossier_skips_active_source_download');
    $actions=collect((new ReflectionMethod(ViewInvoice::class,'getHeaderActions'))->invoke($page))->keyBy(fn($a)=>$a->getName());
    $ok($actions['document']->isHidden(),'archived_dossier_has_no_provider_download_action');
    $ok($actions['restore']->isVisible(),'archived_local_dossier_offers_restore');
    $ok(Http::recorded()->isEmpty(),'zero_provider_http');
} catch(Throwable $e) {
    $failed=true;fwrite(STDERR,json_encode(['type'=>$e::class,'line'=>$e->getLine(),'check'=>$e instanceof LogicException?$e->getMessage():null]).PHP_EOL);
} finally {while($db->transactionLevel())$db->rollBack();}
echo json_encode(['target'=>$env,'checks'=>count($checks),'failed'=>$failed,'rollback'=>true,'outbound'=>0]).PHP_EOL;exit($failed?1:0);

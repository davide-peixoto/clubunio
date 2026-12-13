<?php
if (PHP_SAPI !== 'cli' || !str_starts_with($argv[1] ?? '', 'clubunio_cf_qa_')) exit(2);
$root='/home/runcloud/webapps/ClubUnioProd';
require $root.'/vendor/autoload.php';
require __DIR__.'/AutomaticClubIdentity.next.php';
$app=require $root.'/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
config(['database.connections.clubunio.database'=>$argv[1], 'database.connections.clubunio.host'=>'clubunio.com;hostaddr=127.0.0.1', 'database.connections.clubunio.port'=>5432]);
Illuminate\Support\Facades\DB::purge('clubunio');
$db=Illuminate\Support\Facades\DB::connection('clubunio');
$who=$db->selectOne('select current_database() as db,current_user as role');
if($who->db!==$argv[1] || $who->role!=='clubunio_prod_app')throw new LogicException('Exact isolated runtime identity');
Illuminate\Support\Facades\Http::preventStrayRequests();Illuminate\Support\Facades\Mail::fake();Illuminate\Support\Facades\Queue::fake();Illuminate\Support\Facades\Notification::fake();
$priv=$db->selectOne("select has_table_privilege(current_user,'clubunio.keycloak_account_links','UPDATE') as u,has_table_privilege(current_user,'clubunio.keycloak_account_links','DELETE') as d");
if($priv->u || $priv->d)throw new LogicException('Append-only privileges must remain intact');
$legacyRejected=false;
try{$db->transaction(fn()=> $db->table('clubunio.keycloak_account_links')->lockForUpdate()->first());}catch(Illuminate\Database\QueryException $e){if(($e->errorInfo[0]??null)!=='42501')throw $e;$legacyRejected=true;}
if(!$legacyRejected)throw new LogicException('Original regression not reproduced');
$row=$db->table('clubunio.keycloak_account_links as l')->join('clubunio.accounts as a','a.id','=','l.account_id')->join('clubunio.tenant_accounts as t','t.account_id','=','a.id')->where('t.tenant_id',12)->where('a.active',true)->where('a.api_only',false)->where('l.issuer',config('clubunio-verein-oidc.issuer'))->first(['l.issuer','l.subject','l.account_id','a.username']);
if(!$row)throw new LogicException('Existing identity fixture required');
config(['clubunio-verein-oidc.automatic_identity_tenant_ids'=>[12],'clubunio-keycloak-backchannel.enabled'=>false,'clubunio-keycloak-backchannel.state_enforced'=>false]);
$db->beginTransaction();
try{$actor=App\ClubUnio\Models\Account::findOrFail($row->account_id);$claims=(object)['iss'=>$row->issuer,'sub'=>$row->subject,'email'=>$row->username,'email_verified'=>true,'given_name'=>'Isolated','family_name'=>'Security copy QA','iat'=>time(),'auth_time'=>time()];app(App\ClubUnio\Services\AutomaticClubIdentity::class)->verifiedLogin($actor,$claims);}
finally{$db->rollBack();}
echo json_encode(['actual_runtime_role'=>true,'append_only_rights_preserved'=>true,'original_error_reproduced'=>true,'candidate_verified_login'=>true,'rolled_back'=>true,'provider_requests'=>0]);

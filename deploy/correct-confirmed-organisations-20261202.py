"""Two explicitly user-confirmed PROD organisations; preserve original names and all contact data."""
import hashlib,json,os,socket,subprocess,time
from pathlib import Path
PHP=r"""<?php
$root='/home/runcloud/webapps/ClubUnioProd';require $root.'/vendor/autoload.php';$app=require $root.'/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use App\ClubUnio\Models\{Account,Tenant};use App\ClubUnio\Services\{BackofficeReadContext,MigrationReviewList};use Illuminate\Support\Facades\DB;
$db=DB::connection('clubunio');$who=$db->selectOne('SELECT current_database() AS db,current_user AS role');if($db->getDriverName()!=='pgsql'||$who->db!=='clubunio_prod'||$who->role!=='clubunio_prod_app')exit(2);
$result=app(BackofficeReadContext::class)->withoutSnapshot(function()use($db){return $db->transaction(function()use($db){
 $tenant=Tenant::whereKey(12)->lockForUpdate()->firstOrFail();$actor=Account::findOrFail(106);
 $authorize=function()use($actor,$tenant){abort_unless($actor->fresh()?->hasUnrestrictedBackofficeAccess($tenant)&&app(MigrationReviewList::class)->allowed($actor,$tenant,'members'),403);};$authorize();
 $rows=$db->table('clubunio.members')->where('tenant_id',12)->whereIn('id',[4452,3333])->orderBy('id')->lockForUpdate()->get();abort_unless($rows->count()===2,409);
 $companies=[];foreach($rows as$r){abort_unless(!$r->archived_at&&trim((string)$r->company)===''&&$r->billing_recipient_mode==='legacy'&&$r->billing_representative_id===null,409);
  if($r->id===4452){abort_unless((int)$r->member_number===2070&&$r->last_name==='Bosshard-Farben AG'&&trim((string)$r->first_name)==='',409);$companies[$r->id]=$r->last_name;}
  elseif($r->id===3333){abort_unless((int)$r->member_number===918&&$r->last_name==='Fussballverband'&&$r->first_name==='Nordwestschweiz',409);$companies[$r->id]=trim($r->last_name.' '.$r->first_name);}
 }
 $hash=hash_hmac('sha256',json_encode([$rows,$companies,106,12],JSON_THROW_ON_ERROR),(string)config('app.key'));$expected=EXPECTED;
 if($expected===null)return ['before'=>$rows,'companies'=>$companies,'plan_hash'=>$hash];
 abort_unless(preg_match('/^[a-f0-9]{64}$/D',$expected)&&hash_equals($hash,$expected),409);
 foreach($rows as$r){$before=['company'=>$r->company,'billing_recipient_mode'=>$r->billing_recipient_mode,'billing_representative_id'=>$r->billing_representative_id,'billing_recipient_revision'=>(int)$r->billing_recipient_revision];
  $after=['company'=>$companies[$r->id],'billing_recipient_mode'=>'self','billing_representative_id'=>null,'billing_recipient_revision'=>(int)$r->billing_recipient_revision+1];
  $n=$db->table('clubunio.members')->where('tenant_id',12)->where('id',$r->id)->where('billing_recipient_mode','legacy')->where('billing_recipient_revision',$r->billing_recipient_revision)->update($after);abort_unless($n===1,409);
  $db->table('clubunio.object_changes')->insert(['tenant_id'=>12,'actor_id'=>106,'object_type'=>'members','object_id'=>$r->id,'before_value'=>json_encode($before,JSON_THROW_ON_ERROR),'after_value'=>json_encode($after+['operation'=>'user_confirmed_organisations_20261202'],JSON_THROW_ON_ERROR)]);
  $actual=$db->table('clubunio.members')->where('tenant_id',12)->where('id',$r->id)->first();$old=(array)$r;$new=(array)$actual;foreach(array_keys($after)as$key){unset($old[$key],$new[$key]);}abort_unless($old===$new,409);
 }
 $authorize();return ['target'=>'prod','tenant_id'=>12,'changed_ids'=>[4452,3333],'member_number_918_maps_to_id'=>3333,'changed'=>2,'original_person_and_contact_fields_preserved'=>true,'outbound'=>0];
});});echo json_encode($result,JSON_THROW_ON_ERROR).PHP_EOL;
"""
def main():
 assert os.geteuid()==0 and socket.getfqdn()=='vps.clubunio.com';os.umask(0o077)
 home=Path('/root/clubunio-releases/confirmed-organisations-prod-20261202-'+str(time.time_ns()));home.mkdir(mode=0o700)
 def run(args,data=None):
  r=subprocess.run(args,input=data,capture_output=True)
  if r.returncode:(home/'private-error.log').write_bytes(r.stdout+r.stderr);raise RuntimeError('Correction failed; private evidence retained')
  return r.stdout
 def cli(expected):return json.loads(run(['runuser','-u','clubunio-prod','--','/RunCloud/Packages/php83rc/bin/php'],PHP.replace('EXPECTED','null'if expected is None else "'"+expected+"'").encode('utf-8')))
 preview=cli(None);assert len(preview['before'])==2
 data=json.dumps(preview,ensure_ascii=False).encode('utf-8');key=Path('/root/clubunio-backups/master.key');assert key.is_file()and not key.is_symlink()
 cipher=home/'before.json.enc';run(['openssl','enc','-aes-256-cbc','-salt','-pbkdf2','-iter','200000','-pass','file:'+str(key),'-out',str(cipher)],data)
 decoded=run(['openssl','enc','-d','-aes-256-cbc','-pbkdf2','-iter','200000','-pass','file:'+str(key),'-in',str(cipher)]);assert hashlib.sha256(decoded).digest()==hashlib.sha256(data).digest()
 result=cli(preview['plan_hash']);result['backup']=str(home);result['encrypted_before_image_verified']=True
 (home/'applied.json').write_text(json.dumps(result,indent=2));print(json.dumps(result))
if __name__=='__main__':main()

"""Import seven explicitly authorised PHPMaker PROD settings via private stdin only."""
import base64,hashlib,json,os,socket,subprocess,sys,time
from pathlib import Path

PHP=r'''<?php
$root='/home/runcloud/webapps/ClubUnioProd';require $root.'/vendor/autoload.php';$app=require $root.'/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use App\ClubUnio\Models\{Account,Tenant};use Illuminate\Support\Facades\{DB,Crypt};
try{
$db=DB::connection('clubunio');abort_unless($db->getDatabaseName()==='clubunio_prod'&&$db->selectOne('select current_user as role')->role==='clubunio_prod_app',409);
$source=json_decode(base64_decode('SOURCE'),true,512,JSON_THROW_ON_ERROR);abort_unless(($source['source']??'')==='phpmaker-prod',422);
$keys=['SFV_API_BASE_URL','SFV_APPLICATION_KEY','SFV_APPLICATION_PASS','SFV_CLUB_ID','SFV_LANGUAGE','SFV_SEASON_ID_AUTO','SFV_SEASON_ID'];$values=[];
foreach($source['rows']as$r){$key=trim($r['ParameterName']);abort_unless(in_array($key,$keys,true)&&!isset($values[$key])&&(bool)$r['Aktiv']&&trim((string)$r['ParameterValue'])!=='',422);$values[$key]=trim((string)$r['ParameterValue']);}
abort_unless(count($values)===7&&in_array(rtrim($values['SFV_API_BASE_URL'],'/'),['https://stg-club-api-services.football.ch','https://club-api-services.football.ch'],true)&&preg_match('/^[1-9][0-9]{0,12}$/D',$values['SFV_CLUB_ID'])&&in_array($values['SFV_LANGUAGE'],['1','2','3'],true)&&preg_match('/^[12][0-9]{3}$/D',$values['SFV_SEASON_ID']),422);
$result=app(App\ClubUnio\Services\BackofficeReadContext::class)->withoutSnapshot(fn()=>$db->transaction(function()use($db,$keys,$values){
 $tenant=Tenant::whereKey(12)->lockForUpdate()->firstOrFail();$actor=Account::findOrFail(106);
 $authorize=function()use($actor,$tenant){abort_unless($actor->fresh()?->hasUnrestrictedBackofficeAccess($tenant)&&!app(App\ClubUnio\Services\OwnerSupport::class)->active()&&!$actor->fresh()->api_only,403);};$authorize();
 $before=$db->table('clubunio.tenant_settings')->where('tenant_id',12)->whereIn('key',$keys)->orderBy('key')->lockForUpdate()->get();
 $hash=hash_hmac('sha256',json_encode([$before,$values],JSON_THROW_ON_ERROR),(string)config('app.key'));$expected=EXPECTED;
 if($expected===null)return ['before'=>$before,'plan_hash'=>$hash];
 abort_unless(hash_equals($hash,$expected),409);$changed=0;
 foreach($keys as$key){$row=$before->firstWhere('key',$key);$type=in_array($key,['SFV_CLUB_ID','SFV_LANGUAGE','SFV_SEASON_ID'],true)?'integer':($key==='SFV_SEASON_ID_AUTO'?'boolean':'string');
  $write=['encrypted_value'=>Crypt::encryptString($values[$key]),'enabled'=>true,'updated_at'=>now()];if(in_array($key,['SFV_APPLICATION_KEY','SFV_APPLICATION_PASS'],true))$write['is_secret']=true;
  if($row)$db->table('clubunio.tenant_settings')->where('tenant_id',12)->where('id',$row->id)->update($write);
  else $db->table('clubunio.tenant_settings')->insert($write+['tenant_id'=>12,'area'=>'sfv','key'=>$key,'label'=>$key,'value_type'=>$type,'is_secret'=>in_array($key,['SFV_APPLICATION_KEY','SFV_APPLICATION_PASS'],true)]);
  $changed++;
 }
 $after=$db->table('clubunio.tenant_settings')->where('tenant_id',12)->whereIn('key',$keys)->get();abort_unless($after->count()===7,409);
 foreach($after as$r)abort_unless($r->enabled&&hash_equals($values[$r->key],Crypt::decryptString($r->encrypted_value)),409);
 $db->table('clubunio.object_changes')->insert(['tenant_id'=>12,'actor_id'=>106,'object_type'=>'tenant_settings','object_id'=>12,'before_value'=>null,'after_value'=>json_encode(['operation'=>'import_authorised_phpmaker_sfv_prod_20261202','keys'=>$keys,'source'=>'phpmaker-prod','values_logged'=>false],JSON_THROW_ON_ERROR)]);
 $authorize();return ['target'=>'prod','settings_imported'=>$changed,'values_match_source'=>true,'secrets_encrypted'=>true,'stage_dev_changed'=>false,'schedulers_changed'=>false];
}));echo json_encode($result,JSON_THROW_ON_ERROR);
}catch(Throwable $e){fwrite(STDERR,json_encode(['type'=>$e::class,'line'=>$e->getLine(),'status'=>method_exists($e,'getStatusCode')?$e->getStatusCode():null]).PHP_EOL);exit(1);}
'''

def main():
    assert os.geteuid()==0 and socket.getfqdn()=='vps.clubunio.com';os.umask(0o077)
    source=json.load(sys.stdin);assert source['source']=='phpmaker-prod'
    home=Path('/root/clubunio-releases/legacy-sfv-secrets-prod-'+str(time.time_ns()));home.mkdir(mode=0o700)
    key='/root/clubunio-backups/master.key';assert Path(key).is_file()and not Path(key).is_symlink()
    def run(args,data):
        r=subprocess.run(args,input=data,capture_output=True)
        if r.returncode:(home/'private-error.log').write_bytes(r.stdout+r.stderr);raise RuntimeError('Secret import rejected; private diagnostic retained')
        return r.stdout
    def encrypt(name,data):
        path=home/name;run(['openssl','enc','-aes-256-cbc','-salt','-pbkdf2','-iter','200000','-pass','file:'+key,'-out',str(path)],data)
        decoded=run(['openssl','enc','-d','-aes-256-cbc','-pbkdf2','-iter','200000','-pass','file:'+key,'-in',str(path)],None);assert hashlib.sha256(decoded).digest()==hashlib.sha256(data).digest()
    raw=json.dumps(source).encode();encoded=base64.b64encode(raw).decode();encrypt('source.json.enc',raw)
    def cli(expected):return json.loads(run(['runuser','-u','clubunio-prod','--','/RunCloud/Packages/php83rc/bin/php'],PHP.replace('SOURCE',encoded).replace('EXPECTED','null' if expected is None else "'"+expected+"'").encode()))
    preview=cli(None);encrypt('before.json.enc',json.dumps(preview).encode());result=cli(preview['plan_hash']);result['backup']=str(home);result['encrypted_before_verified']=True
    (home/'complete.json').write_text(json.dumps(result,indent=2));print(json.dumps(result))

if __name__=='__main__':main()

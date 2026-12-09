"""PROD-only private stdin plan; encrypted before image and transactional application."""
import base64,hashlib,json,os,socket,subprocess,time
from pathlib import Path

BOOT=r'''<?php
$root='/home/runcloud/webapps/ClubUnioProd';require $root.'/vendor/autoload.php';$app=require $root.'/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$db=Illuminate\Support\Facades\DB::connection('clubunio');
abort_unless($db->getDatabaseName()==='clubunio_prod'&&$db->selectOne('select current_user as role')->role==='clubunio_prod_app',409);
$plan=json_decode(base64_decode('PLAN'),true,512,JSON_THROW_ON_ERROR);
$tenant=App\ClubUnio\Models\Tenant::findOrFail(12);$actor=App\ClubUnio\Models\Account::findOrFail(106);
abort_unless($actor->hasUnrestrictedBackofficeAccess($tenant)&&app(App\ClubUnio\Services\MigrationReviewList::class)->allowed($actor,$tenant,'members'),403);
try{BODY}catch(Throwable $e){fwrite(STDERR,json_encode(['type'=>$e::class,'line'=>$e->getLine()]).PHP_EOL);exit(1);}
'''

def main():
    import sys
    assert os.geteuid()==0 and socket.getfqdn()=='vps.clubunio.com';os.umask(0o077)
    plan=json.load(sys.stdin);assert plan['target']=='prod' and plan['tenant_id']==12 and 0<len(plan['plan'])<=2000
    home=Path('/root/clubunio-releases/association-fill-prod-'+str(time.time_ns()));home.mkdir(mode=0o700)
    key='/root/clubunio-backups/master.key';assert Path(key).is_file() and not Path(key).is_symlink()
    def run(args,data=None):
        r=subprocess.run(args,input=data,capture_output=True)
        if r.returncode:
            (home/'private-error.log').write_bytes(r.stdout+r.stderr)
            raise RuntimeError('Import rejected; private diagnostics retained')
        return r.stdout
    def encrypt(name,data):
        dest=home/name
        run(['openssl','enc','-aes-256-cbc','-salt','-pbkdf2','-iter','200000','-pass','file:'+key,'-out',str(dest)],data)
        decoded=run(['openssl','enc','-d','-aes-256-cbc','-pbkdf2','-iter','200000','-pass','file:'+key,'-in',str(dest)])
        assert hashlib.sha256(decoded).digest()==hashlib.sha256(data).digest()
    raw=json.dumps(plan,ensure_ascii=False).encode('utf-8');encoded=base64.b64encode(raw).decode()
    def cli(body):return run(['runuser','-u','clubunio-prod','--','/RunCloud/Packages/php83rc/bin/php'],BOOT.replace('PLAN',encoded).replace('BODY',body).encode('utf-8'))
    encrypt('plan.json.enc',raw)
    before=cli("$ids=array_column($plan['plan'],'member_id');$rows=$db->table('clubunio.members')->where('tenant_id',12)->whereIn('id',$ids)->orderBy('id')->get();abort_unless($rows->count()===count($ids),409);echo json_encode($rows,JSON_THROW_ON_ERROR);")
    encrypt('before.json.enc',before)
    result=json.loads(cli("echo json_encode(app(App\\ClubUnio\\Services\\AssociationMemberImport::class)->apply($actor,$tenant,$plan),JSON_THROW_ON_ERROR);"))
    assert result['changed_members']==len(plan['plan'])
    result.update(target='prod',backup=str(home),encrypted_before_image_verified=True)
    (home/'complete.json').write_text(json.dumps(result,indent=2));print(json.dumps(result))

if __name__=='__main__':main()

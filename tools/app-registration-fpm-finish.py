"""Bounded completion of the copy-tested App release after the wrong FPM unit stopped its final step."""
import base64,fcntl,hashlib,importlib.util,json,os
from pathlib import Path
import shutil,subprocess,sys

HOME=Path('/root/clubunio-releases/app-registration-correction-20261205')
ROOT=Path('/root/clubunio-svs-production')
FAILED=ROOT/'release-checks/7bea7367c14446c1a58e0cf8a91ed923/apply-fe3bb62f73c1425780e5f30ed84a6c93'
APP=Path('/home/runcloud/webapps/ClubUnioProd')
PHP='/RunCloud/Packages/php83rc/bin/php'
UNIT='php83rc-fpm'

def sha(p):return hashlib.sha256(p.read_bytes()).hexdigest()
def run(args,data=None,cwd=None):
 p=subprocess.run(args,input=data,capture_output=True,cwd=cwd)
 if p.returncode:
  (HOME/'finish-private-error.log').write_bytes(p.stdout+p.stderr)
  raise RuntimeError('Bounded completion stopped; private diagnostic retained')
 return p.stdout
def load(path,name):
 s=importlib.util.spec_from_file_location(name,path);m=importlib.util.module_from_spec(s);s.loader.exec_module(m);return m

def verify():
 p=json.loads((HOME/'plan-resumed.json').read_text())
 assert p['release_id']=='7bea7367c14446c1a58e0cf8a91ed923'
 for n,h in p['artifacts'].items():assert sha(Path(n))==h,'Old sealed release artifact changed'
 payload=json.loads((HOME/'prod-payload.json').read_text())
 for n,b in payload['files'].items():assert sha(APP/n)==hashlib.sha256(base64.b64decode(b)).hexdigest(),'Partial runtime differs from exact tested candidate'
 backup=HOME/'prod/source-before'
 for n,h in payload['before'].items():
  if h is not None:assert sha(backup/n)==h,'Source backup differs'
 assert sha(backup/'.env')==payload['protected']['.env']
 assert sha(backup/'bootstrap/cache/config.php')==payload['protected']['bootstrap/cache/config.php']
 # Derive the exact candidate from the immutable old private cache; no live hash adoption.
 check=r'''$before=require $argv[1];$expected=$before;$x=&$expected['clubunio-mobile']['public_identity'];
$x['enabled']=true;$x['registration_enabled']=true;$x['keycloak_registration_enabled']=true;
$x['registration_only_tenant_slugs']=array_values(array_unique([...($x['registration_only_tenant_slugs']??[]),...array_diff(['sv-sissach'],$x['tenant_slugs'])]));
$x['origins']=array_values(array_unique([...$x['origins'],$expected['clubunio-verein-oidc']['origin']]));
$x['tenant_slugs']=array_values(array_unique([...$x['tenant_slugs'],'sv-sissach']));
$actual=require $argv[2];if(serialize($expected)!==serialize($actual))exit(3);
require $argv[3].'/vendor/autoload.php';
$flags=['CLUBUNIO_MOBILE_IDENTITY_ENABLED'=>'true','CLUBUNIO_MOBILE_IDENTITY_REGISTRATION_ENABLED'=>'true','CLUBUNIO_MOBILE_IDENTITY_KEYCLOAK_REGISTRATION_ENABLED'=>'true',
'CLUBUNIO_MOBILE_IDENTITY_ORIGINS'=>implode(',',$x['origins']),'CLUBUNIO_MOBILE_IDENTITY_TENANT_SLUGS'=>implode(',',$x['tenant_slugs']),
'CLUBUNIO_MOBILE_IDENTITY_REGISTRATION_ONLY_TENANT_SLUGS'=>implode(',',$x['registration_only_tenant_slugs'])];
$old=file($argv[4],FILE_IGNORE_NEW_LINES);$now=file($argv[3].'/.env',FILE_IGNORE_NEW_LINES);
$filter=fn($line)=>!array_key_exists(explode('=',$line,2)[0],$flags);
if(array_values(array_filter($old,$filter))!==array_values(array_filter($now,$filter)))exit(4);
$env=Dotenv\Dotenv::parse(file_get_contents($argv[3].'/.env'));
foreach($flags as$k=>$v)if(($env[$k]??null)!==$v)exit(5);
echo 'exact';'''
 assert run([PHP,'-r',check,str(backup/'bootstrap/cache/config.php'),str(APP/'bootstrap/cache/config.php'),str(APP),str(backup/'.env')])==b'exact'
 policy=load(HOME/'keycloak-app-registration-policy-release.py','policy');base=policy.load()
 actual=base.snapshot('keycloak');actual['settings']['reset_password']=base.read('keycloak',"select reset_password_allowed from realm where name='clubunio'")=='t'
 policy.validate(json.loads((HOME/'identity-before.json').read_text()),actual)
 assert run(['systemctl','is-active',UNIT]).strip()==b'active'
 assert b'/RunCloud/Packages/php83rc/'in run(['systemctl','show',UNIT,'--property=ExecStart','--value'])
 return p

def main():
 assert os.geteuid()==0 and len(sys.argv)==2;os.umask(0o077)
 action=sys.argv[1]
 if action=='recover-permit':
  with(ROOT/'cycle.lock').open('a')as lock:
   fcntl.flock(lock,fcntl.LOCK_EX|fcntl.LOCK_NB)
   assert not(ROOT/'live-enabled.json').exists()
   assert json.loads((FAILED/'failed.json').read_text())['status']=='release_failed_import_disabled'
   p=verify();previous=FAILED/'live-enabled.failed.json';permit=json.loads(previous.read_text())
   assert permit['release_sha256']==sha(ROOT/'release-files.json')
   assert all(sha(ROOT/'code'/n)==h for n,h in json.loads((ROOT/'release-files.json').read_text()).items())
   runtime=json.loads((ROOT/'runtime-files.json').read_text());assert runtime==p['expected_runtime']
   assert all(sha(APP/n)==h for n,h in runtime.items())
   gate=load(ROOT/'release-gate/prod-release-svs-gate.py','gate')
   shape=gate.schema('clubunio_prod',HOME)
   assert shape==json.loads((FAILED/'schema-before.json').read_text())
   assert gate.contract(shape)==json.loads((ROOT/'code'/gate.CONTRACT).read_text())
   shutil.copy2(previous,ROOT/'live-enabled.json');assert sha(ROOT/'live-enabled.json')==sha(previous)
   proof={'passed':True,'exact_copy_tested_candidate_installed':True,'private_configuration_derived_from_original_backup':True,
    'identity_accounts_credentials_roles_preserved':True,'frozen_and_history_runtime_unchanged':True,'full_schema_unchanged':True,
    'restored_only_identical_pre_release_permit':True,'business_data_or_field_baseline_writes':False,'correct_fpm_unit_active':UNIT}
   (HOME/'fpm-permit-recovery.json').write_text(json.dumps(proof,indent=2)+'\n');print(json.dumps(proof))
 elif action=='finish-prod':
  run(['/usr/bin/python3',str(ROOT/'release-gate/prod-release-svs-gate.py'),'authorize','--ticket',os.environ['CLUBUNIO_SVS_RELEASE_TICKET'],
       '--command-json',json.dumps(['/usr/bin/python3',*sys.argv])])
  verify();assert json.loads((HOME/'fpm-permit-recovery.json').read_text())['passed']
  run(['systemctl','reload',UNIT]);assert run(['systemctl','is-active',UNIT]).strip()==b'active'
  code=r"require 'vendor/autoload.php';$a=require 'bootstrap/app.php';$a->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();if(!app(App\ClubUnio\Mobile\MobileKeycloakRegistration::class)->configured())exit(3);echo 'ready';"
  assert run(['runuser','-u','clubunio-prod','--',PHP,'-r',code],cwd=APP)==b'ready'
  verify()
  result={'passed':True,'target':'prod','files':8,'fpm_unit':UNIT,'actual_app_user_bootstrap':True,'source_reapplied':False,'provider_calls':0,'emails_sent':0}
  (HOME/'prod/applied.json').write_text(json.dumps(result,indent=2)+'\n');print(json.dumps(result))
 elif action=='verify':verify();print(json.dumps({'passed':True,'exact_partial_candidate':True}))
 else:raise ValueError('Unknown action')

if __name__=='__main__':main()

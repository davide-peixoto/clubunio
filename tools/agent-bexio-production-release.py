"""Prepare pinned Stage/PROD invoice transport; PROD uses the mandatory fresh-copy gate."""
import base64
import hashlib
import json
from pathlib import Path
import runpy
import shlex
import subprocess
import sys
import tempfile

ROOT = Path(__file__).resolve().parents[1]
NAMES = runpy.run_path(str(ROOT / 'deploy/agent-bexio-production-owner.py'))['NAMES']
HOST = 'root@vps.clubunio.com'


def remote(code):
    r = subprocess.run(['ssh', '-o', 'BatchMode=yes', HOST, 'python3 -c ' + shlex.quote(code)], capture_output=True)
    if r.returncode:
        # Do not expose root-private subprocess diagnostics or configuration.
        raise RuntimeError('Remote preparation or gate stopped; private diagnostics retained')
    return json.loads(r.stdout)


def main():
    env, mode = sys.argv[1:3]
    due_days = int(sys.argv[3]) if len(sys.argv) == 4 else 29
    assert due_days in [29, 30]
    assert env in ['stage', 'prod'] and mode in ['prepare', 'deploy', 'make', 'inspect', 'seal', 'apply']
    home = '/root/clubunio-releases/agent-bexio-production-' + env + '-20261207'
    work = ROOT / 'storage/framework/testing/agent-bexio-production-20261207'
    work.mkdir(parents=True, exist_ok=True)
    evidence = ROOT / 'deploy/evidence/agent-bexio-production-20261207'
    evidence.mkdir(parents=True, exist_ok=True)
    if mode == 'prepare':
        feature = subprocess.check_output(['git', 'rev-parse', 'HEAD'], cwd=ROOT).decode().strip()
        protected = ['.env', '.env.postgresql.local', 'bootstrap/cache/config.php', 'composer.lock',
                     'app/ClubUnio/Services/MessageDeliveryGate.php', 'config/clubunio-message-delivery.php']
        native = remote("from pathlib import Path;import base64,json,hashlib;r=Path('/home/runcloud/webapps/ClubUnio" + env.capitalize()
                        + "');print(json.dumps({'files':{n:base64.b64encode((r/n).read_bytes()).decode()if(r/n).is_file()else None for n in "
                        + repr(NAMES) + "},'protected':{n:hashlib.sha256((r/n).read_bytes()).hexdigest()if(r/n).is_file()else None for n in " + repr(protected) + "}}))")

        def git(ref, name):
            r = subprocess.run(['git', 'show', ref + ':' + name], cwd=ROOT, capture_output=True)
            return None if r.returncode else r.stdout.replace(b'\r\n', b'\n').replace(b'clubora.', b'clubunio.')

        files = {}; before = {}
        for name in NAMES:
            raw = base64.b64decode(native['files'][name]) if native['files'][name] is not None else None
            before[name] = hashlib.sha256(raw).hexdigest() if raw is not None else None
            base, new = git('2aa86f32', name), git(feature, name)
            assert new is not None, 'Commit the reviewed source before preparing'
            if base is None:
                prior_stage = git('02594441', name)
                assert raw is None or raw.replace(b'\r\n', b'\n') in [new, prior_stage], 'Unexpected existing new file: ' + name
                out = new
            else:
                assert raw is not None
                with tempfile.TemporaryDirectory() as temp:
                    paths = [Path(temp) / p for p in ['native', 'base', 'feature']]
                    for p, data in zip(paths, [raw.replace(b'\r\n', b'\n'), base, new]): p.write_bytes(data)
                    merged = subprocess.run(['git', 'merge-file', '--stdout', *map(str, paths)], capture_output=True)
                    if merged.returncode:
                        (work / (env + '-' + Path(name).name + '.conflict')).write_bytes(merged.stdout)
                        raise RuntimeError('Review native merge conflict: ' + name)
                    out = merged.stdout
            files[name] = base64.b64encode(out).decode()
        manifest = dict(target=env, source_commit=feature, files=files, before=before,
                        protected_before=native['protected'], configuration={})
        p = work / (env + '-payload.json')
        p.write_text(json.dumps(manifest))
        remote('import os,json;from pathlib import Path;os.umask(0o077);Path(' + repr(home) + ').mkdir(mode=0o700,parents=True,exist_ok=True);print(json.dumps(True))')
        for local, dest in [(p, 'payload.json'), (ROOT / 'deploy/agent-bexio-production-owner.py', 'owner.py')]:
            subprocess.run(['scp', '-q', str(local), HOST + ':' + home + '/' + dest], check=True, capture_output=True)
        if env == 'prod':
            code = r'''
import json,hashlib,subprocess,os,re
from pathlib import Path
h=Path(HOME);app=Path('/home/runcloud/webapps/ClubUnioProd');p=h/'payload.json';m=json.loads(p.read_text());php='/RunCloud/Packages/php83rc/bin/php'
def sha(p):return hashlib.sha256(p.read_bytes()).hexdigest()
assert all((sha(app/n)if(app/n).is_file()else None)==v for n,v in m['protected_before'].items())
# GET only, through the independent existing PROD connection. No token output.
probe=r"""<?php
require 'vendor/autoload.php';$app=require 'bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
set_exception_handler(function(Throwable $e){exit(1);});
$t=App\ClubUnio\Models\Tenant::where('slug','sv-sissach')->sole();abort_unless((int)$t->id===12&&config('app.url')==='https://app.clubunio.com'&&$t->accounting_provider==='bexio',409);
$token=app(App\ClubUnio\Services\BexioConnectionService::class)->accessToken($t);$rows=app(App\ClubUnio\Services\BexioSandboxClient::class)->get($token,'/2.0/company_profile');abort_unless(array_is_list($rows)&&count($rows)===1&&($rows[0]['name']??'')==='Sportverein Sissach',409);
$sort=function(array $a)use(&$sort){if(!array_is_list($a))ksort($a);foreach($a as &$v)if(is_array($v))$v=$sort($v);return $a;};
$connection=app(App\ClubUnio\Services\BexioConnectionService::class)->connection($t);$actor=App\ClubUnio\Models\Account::findOrFail($connection['connected_by']??0);abort_unless($actor->active&&!$actor->api_only&&App\ClubUnio\Services\BexioConnectionService::canManage($actor,$t)&&$actor->hasUnrestrictedBackofficeAccess($t),403);
$client=app(App\ClubUnio\Services\BexioSandboxClient::class);$banks=array_values(array_filter($client->get($token,'/3.0/banking/accounts'),fn($r)=>($r['id']??null)===1&&($r['name']??null)==='Basellandschaftliche Kantonalbank'&&($r['currency_id']??null)===1));abort_unless(count($banks)===1,409);
$parameters=[];foreach(['BEXIO_LANGUAGE_ID'=>'1','BEXIO_BANK_ACCOUNT_ID'=>'1','BEXIO_INVOICE_DUE_DAYS'=>'__PLANNED_DUE_DAYS__'] as $key=>$value){$row=App\ClubUnio\Models\Setting::where('tenant_id',$t->id)->where('area','bexio')->where('key',$key)->sole();abort_unless(trim(Illuminate\Support\Facades\Crypt::decryptString($row->encrypted_value))===''&&$row->enabled,409);$parameters[]=['id'=>$row->id,'key'=>$key,'before'=>$row->encrypted_value,'after'=>Illuminate\Support\Facades\Crypt::encryptString($value),'updated_at'=>$row->getRawOriginal('updated_at')];}
echo json_encode(['pin'=>['connection_hash'=>app(App\ClubUnio\Services\BexioSandboxFixtureService::class)->connectionHash($t),'profile_sha256'=>hash('sha256',json_encode($sort($rows[0]),JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE))],'parameters'=>$parameters,'actor_id'=>$actor->id]);
"""
r=subprocess.run(['runuser','-u','clubunio-prod','--',php],input=probe.encode(),cwd=app,capture_output=True);assert r.returncode==0
prepared=json.loads(r.stdout);pin=prepared['pin'];assert pin=={'connection_hash':'bb12629d3d897e8d8c010289604742a26896bd0ac53592659bbc061aef465943','profile_sha256':'cdf56ff113b7af3bb47e31c01abbddd142d25890a7c83c4a9c90344fe666f861'},'Company or connection changed since review'
def q(s):return 'NULL'if s is None else "'"+str(s).replace("'","''")+"'"
def sql(restore=False):
 lines=["BEGIN;SET LOCAL lock_timeout='10s';", "DO $$ BEGIN IF current_database()<>'clubunio_prod' OR current_user<>'postgres' THEN RAISE EXCEPTION 'Wrong target'; END IF; END $$;", "SELECT id FROM clubunio.tenants WHERE id=12 AND slug='sv-sissach' AND accounting_provider='bexio' FOR UPDATE;"]
 lines.append("DO $$ BEGIN IF NOT EXISTS(SELECT 1 FROM clubunio.accounts a JOIN clubunio.tenant_accounts m ON m.account_id=a.id WHERE a.id="+str(prepared['actor_id'])+" AND a.active AND NOT a.api_only AND m.tenant_id=12 AND m.role='admin') THEN RAISE EXCEPTION 'Administrator authorization changed'; END IF; END $$;")
 for row in prepared['parameters']:
  expected=row['after'if restore else'before'];value=row['before'if restore else'after'];where='id='+str(row['id'])+" AND tenant_id=12 AND area='bexio' AND key="+q(row['key'])+' AND enabled AND encrypted_value='+q(expected)
  lines.append('DO $$ BEGIN IF NOT EXISTS(SELECT 1 FROM clubunio.tenant_settings WHERE '+where+" FOR UPDATE) THEN RAISE EXCEPTION 'Bexio parameter changed'; END IF; END $$;")
  lines.append('UPDATE clubunio.tenant_settings SET encrypted_value='+q(value)+',updated_at='+(q(row['updated_at'])if restore else'now()')+' WHERE '+where+';')
  lines.append('INSERT INTO clubunio.setting_changes(tenant_id,setting_id,actor_id)VALUES(12,'+str(row['id'])+','+str(prepared['actor_id'])+');')
 lines.append('COMMIT;');return '\n'.join(lines)+'\n'
apply_sql=h/'parameters.sql';restore_sql=h/'restore-parameters.sql';apply_sql.write_text(sql());restore_sql.write_text(sql(True))
m['parameter_changes']={'rows':3,'actor_id':prepared['actor_id'],'due_days':__PLANNED_DUE_DAYS__,'apply':{'candidate':str(apply_sql),'sha256':sha(apply_sql)},'restore':{'candidate':str(restore_sql),'sha256':sha(restore_sql)}}
cfg={'production_enabled':True,'production_companies':{'12':pin}}
env=(app/'.env').read_bytes();assert not re.search(rb'(?m)^\s*(?:export\s+)?CLUBUNIO_ASSISTANT_BEXIO_PRODUCTION_(?:ENABLED|COMPANIES)\s*=',env),'Existing activation needs separate review'
next_env=h/'activation.env';next_env.write_bytes(env+(b''if env.endswith(b'\n')else b'\n')+b'CLUBUNIO_ASSISTANT_BEXIO_PRODUCTION_ENABLED=true\n'+('CLUBUNIO_ASSISTANT_BEXIO_PRODUCTION_COMPANIES=\''+json.dumps(cfg['production_companies'],separators=(',',':'))+'\'\n').encode());next_env.chmod(0o600)
next_cache=h/'activation-config.php'
builder="$c=require $argv[1];$c['clubunio-assistant-bexio']=json_decode($argv[3],true,512,JSON_THROW_ON_ERROR);file_put_contents($argv[2],'<?php return '.var_export($c,true).';'.PHP_EOL);$before=require $argv[1];$after=require $argv[2];unset($before['clubunio-assistant-bexio'],$after['clubunio-assistant-bexio']);if($before!==$after)exit(2);"
r=subprocess.run([php,'-r',builder,str(app/'bootstrap/cache/config.php'),str(next_cache),json.dumps(cfg)],capture_output=True);assert r.returncode==0;next_cache.chmod(0o600)
m['configuration']={'.env':{'candidate':str(next_env),'sha256':sha(next_env)},'bootstrap/cache/config.php':{'candidate':str(next_cache),'sha256':sha(next_cache)}};m['production_pin']=pin;p.write_text(json.dumps(m));print(json.dumps({'prepared':True,'source_commit':m['source_commit'],'files':len(m['files']),'activation_tenant':12}))
'''.replace('HOME', repr(home)).replace('__PLANNED_DUE_DAYS__', str(due_days))
            result = remote(code)
        else:
            result = dict(prepared=True, source_commit=feature, files=len(files), target=env)
    elif mode == 'deploy':
        assert env == 'stage', 'PROD only through apply'
        result = remote("import subprocess,json;from pathlib import Path;import hashlib;h=Path(" + repr(home) + ");p=h/'payload.json';r=subprocess.run(['/usr/bin/python3',str(h/'owner.py'),'stage',str(p),hashlib.sha256(p.read_bytes()).hexdigest()],capture_output=True);(h/'private-deploy.log').write_bytes(r.stdout+r.stderr);assert r.returncode==0;print(r.stdout.decode())")
    elif mode == 'make':
        assert env == 'prod'
        result = remote(r'''
import json,hashlib,base64,datetime,uuid
from pathlib import Path
h=Path(HOME);r=Path('/root/clubunio-svs-production');app=Path('/home/runcloud/webapps/ClubUnioProd')
def sha(p):return hashlib.sha256(p.read_bytes()).hexdigest()
p=h/'payload.json';m=json.loads(p.read_text());runtime=json.loads((r/'runtime-files.json').read_text());assert all(sha(app/n)==v for n,v in runtime.items()),'Unreviewed history runtime drift'
assert all((sha(app/n)if(app/n).exists()else None)==v for n,v in m['before'].items())
snapshots=sorted((r/'runs').glob('*/source/manifest.json'),key=lambda p:p.stat().st_mtime,reverse=True)
snapshot=next(p for p in snapshots if(datetime.datetime.now(datetime.timezone.utc)-datetime.datetime.fromisoformat(json.loads(p.read_text())['completed_utc'])).total_seconds()<10800)
expected={n:hashlib.sha256(base64.b64decode(m['files'][n])).hexdigest()if n in m['files']else v for n,v in runtime.items()}
owner=h/'owner.py';gate=r/'release-gate/prod-release-svs-gate.py';artifacts=[owner,p]+[Path(v['candidate'])for v in m['configuration'].values()]
dml=m.get('parameter_changes');copy=None;live=None
if dml:
 live=Path(dml['apply']['candidate']);copy=h/'copy-parameters.sql';assert sha(live)==dml['apply']['sha256'];copy.write_text(live.read_text().replace('clubunio_prod','__CLUBUNIO_REHEARSAL_DATABASE__'));artifacts += [live,copy,Path(dml['restore']['candidate'])]
plan={'version':1,'release_id':uuid.uuid4().hex,'source_commit':m['source_commit'],'gate_sha256':sha(gate),'target':'clubunio_prod','direction':'phpmaker_prod_to_clubunio_prod','snapshot_dir':str(snapshot.parent),'migration_sql':str(copy)if copy else None,'migration_live_sql':str(live)if live else None,'artifacts':{str(a):sha(a)for a in artifacts},'expected_runtime':expected,'commands':[['/usr/bin/python3',str(owner),'prod',str(p),sha(p)]]}
(h/'plan.json').write_text(json.dumps(plan,indent=2));print(json.dumps({'prepared':True,'release_id':plan['release_id'],'snapshot_utc':json.loads(snapshot.read_text())['completed_utc']}))
'''.replace('HOME', repr(home)))
    else:
        assert env == 'prod'
        result = remote(r'''
from pathlib import Path
import json,subprocess
h=Path(HOME);mode=MODE
if mode=='seal':
 result=json.loads((h/'gate-inspect.json').read_text());p=Path(result['private_proof']);before=json.loads((p.parent/'schema-before.json').read_text());after=json.loads((p.parent/'schema-candidate.json').read_text());assert before==after,'Unexpected code/config-only schema change'
 plan=json.loads((h/'plan.json').read_text());plan['expected_schema_sha256']=result['schema_sha256'];(h/'plan.json').write_text(json.dumps(plan,indent=2));print(json.dumps({'sealed':True,'schema_sha256':result['schema_sha256'],'migrations':len(after['migrations'])}));raise SystemExit(0)
r=subprocess.run(['/usr/bin/python3','/root/clubunio-svs-production/release-gate/prod-release-svs-gate.py',mode,'--plan',str(h/'plan.json')],capture_output=True);(h/('gate-'+mode+'-private.log')).write_bytes(r.stdout+r.stderr);assert r.returncode==0,'Gate stopped; private diagnostic retained';result=json.loads(r.stdout);(h/('gate-'+mode+'.json')).write_text(json.dumps(result,indent=2));print(json.dumps(result))
'''.replace('HOME', repr(home)).replace('MODE', repr(mode)))
    (evidence / (env + '-' + mode + '.json')).write_text(json.dumps(result, indent=2) + '\n')
    print(json.dumps(result))


if __name__ == '__main__':
    main()

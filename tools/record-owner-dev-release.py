"""Collect only non-secret Owner DEV release proofs; never copy runtime config."""
import datetime
import json
import shlex
from pathlib import Path
import subprocess

ROOT=Path(__file__).resolve().parents[1]
OUT=ROOT/'deploy/evidence/owner-dev-20261201'
PRIVATE=ROOT/'storage/framework/testing/owner-dev-release'

def remote(host,path,sudo=False):
    assert path.startswith(('/root/clubunio-owner-platform-20261201/','/root/clubunio-releases/owner-platform-dev-20261201/'))
    command=('sudo ' if sudo else '')+'cat '+path
    return json.loads(subprocess.check_output(['ssh','-o','BatchMode=yes',host,command]))

def main():
    OUT.mkdir(parents=True,exist_ok=True)
    pi='admin@svs-pi-server'; vps='root@vps.clubunio.com'
    home='/root/clubunio-owner-platform-20261201/'
    dbhome='/root/clubunio-releases/owner-platform-dev-20261201/'
    manifest=remote(pi,home+'manifest.json',True)
    complete=remote(pi,home+'complete.json',True)
    qa=remote(pi,home+'runtime-qa.json',True)
    backup=remote(vps,dbhome+'backup-verified.json')
    ddl=remote(vps,dbhome+'ddl-applied.json')
    assert complete['installed'] and complete['files']==len(manifest)==83
    # Verify the observed runtime rather than only trusting the earlier installer.
    probe=r'''
import hashlib,json,pathlib,sys
manifest=json.load(sys.stdin); app=pathlib.Path('/var/www/svs-laravel/current').resolve()
bad=[p for p,h in manifest.items() if not (app/p).is_file() or hashlib.sha256((app/p).read_bytes()).hexdigest()!=h]
print(json.dumps({'files':len(manifest),'mismatches':bad,'maintenance':(app/'storage/framework/down').exists()}))
'''
    verified=json.loads(subprocess.check_output(['ssh','-o','BatchMode=yes',pi,'sudo python3 -c '+shlex.quote(probe)],input=json.dumps(manifest).encode()))
    assert not verified['mismatches'] and not verified['maintenance']
    statement="SELECT json_build_object('support_sessions',(SELECT count(*) FROM clubunio.owner_support_sessions),'onboarding',(SELECT count(*) FROM clubunio.platform_onboarding),'imports',(SELECT count(*) FROM clubunio.platform_imports),'subscriptions',(SELECT count(*) FROM clubunio.platform_subscriptions),'smtp',(SELECT count(*) FROM clubunio.platform_tenant_smtp))"
    row_counts=json.loads(subprocess.check_output(['ssh','-o','BatchMode=yes',vps,'sudo -u postgres psql -X -At -v ON_ERROR_STOP=1 -d clubunio_dev -c '+shlex.quote(statement)]))
    unchanged={}
    for environment in ['stage','prod']:
        query="SELECT to_regclass('clubunio.owner_support_sessions') IS NULL"
        answer=subprocess.check_output(['ssh','-o','BatchMode=yes',vps,'sudo -u postgres psql -X -At -d clubunio_'+environment+' -c '+shlex.quote(query)]).decode().strip()
        assert answer=='t'
        unchanged[environment]=True
    evidence={'recorded_at':datetime.datetime.now(datetime.timezone.utc).isoformat(),
        'environment':'dev','base_implementation':'1d0f310bb7ec977f2fcb39103522943e5d54dbc0',
        'release_path':complete['release'],'runtime_files':len(manifest),'hash_verification':verified,
        'backup':backup,'database':ddl,'runtime':complete,
        'http':json.loads((PRIVATE/'http.json').read_text()),
        'stage_prod_changed':False,'owner_tables_absent_on_other_instances':unchanged,'interactive_browser_acceptance':False,
        'native_platform_policy':'Existing OIDC guard, origin, expiry and fresh platform role; no WebAssurance/MFA proof added or claimed.',
        'new_table_row_counts_at_verification':row_counts}
    for name,value in [('release.json',evidence),('runtime-manifest.json',manifest),('runtime-qa.json',qa)]:
        (OUT/name).write_text(json.dumps(value,indent=2,ensure_ascii=False)+'\n',encoding='utf-8',newline='\n')
    print(json.dumps({'evidence_files':3,'runtime_files':len(manifest),'all_hashes_match':True,'checks':complete['checks']}))

if __name__=='__main__': main()

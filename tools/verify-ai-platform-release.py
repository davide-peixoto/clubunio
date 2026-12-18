"""Read-only AI release hashes, native read access, HTTPS, and production gate proof."""
import json
import sys
import hashlib
from pathlib import Path
import runpy
import urllib.error
import urllib.request

ROOT = Path(__file__).resolve().parents[1]
COMMON = runpy.run_path(str(ROOT / 'tools/main-runtime-promotion.py'))
WORK = ROOT / 'storage/app/private/ai-platform-20261210'
OUT = ROOT / 'deploy/evidence/ai-platform-20261210'


class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, request, response, code, message, headers, newurl):
        return None


def main():
    OUT.mkdir(parents=True, exist_ok=True)
    selected=sys.argv[1:] or ['dev','stage','prod']
    assert all(x in ['dev','stage','prod']for x in selected)
    for env, origin in [('dev', 'https://dev.clubunio.ch'), ('stage', 'https://stage.clubunio.com'), ('prod', 'https://app.clubunio.com')]:
        if env not in selected: continue
        manifest = json.loads((WORK / (env + '-payload.json')).read_text())
        home = '/root/clubunio-releases/ai-platform-' + env + '-20261210'
        code = """from pathlib import Path
import hashlib,json,subprocess
h=Path(HOME);m=json.loads((h/'payload.json').read_text());r=Path(ROOT).resolve();user=USER
sha=lambda p:hashlib.sha256(p.read_bytes()).hexdigest()if p.is_file()else None
readable={n:subprocess.run(['runuser','-u',user,'--','test','-r',str(r/n)],capture_output=True).returncode==0 for n in m['files']}
installed=json.loads((h/'installed.json').read_text())
cost_scheduler={}
if m.get('cost_units'):
 assert all(sha(Path('/etc/systemd/system')/n)==m['cost_unit_hashes'][n]for n in m['cost_units'])
 timer='clubunio-openai-costs-'+m['target']+'.timer';service=timer.removesuffix('.timer')+'.service'
 assert subprocess.check_output(['systemctl','is-enabled',timer],text=True).strip()=='enabled'
 assert subprocess.check_output(['systemctl','is-active',timer],text=True).strip()=='active'
 state=dict(x.split('=',1)for x in subprocess.check_output(['systemctl','show',service,'-p','Result','-p','ExecMainStatus'],text=True).splitlines()if'='in x)
 assert state.get('Result')=='success'and state.get('ExecMainStatus')=='0'
 cost_scheduler={'kind':'dedicated-cost-only','enabled':True,'active':True,'last_exit':0,'first_run':installed['cost_scheduler']['first_run'],'calendar':'*-*-* 03:40:00 Europe/Zurich'}
else:
 active=any(subprocess.run(['systemctl','is-active','--quiet',n],capture_output=True).returncode==0 for n in ['clubora-scheduler.timer','clubunio-scheduler.timer'])
 assert m['target']=='dev'and active
 cost_scheduler={'kind':'existing-dev-application-scheduler','active':True,'dedicated_duplicate':False}
print(json.dumps({'target':m['target'],'source_commit':installed['source_commit'],'hashes':{n:sha(r/n)for n in m['files']},'readable':readable,'cost_scheduler':cost_scheduler,'protected_configuration_unchanged':all(sha(r/n)==v for n,v in m['protected'].items()),'earlier_selected_source_repairs':sum(len(json.loads(p.read_text()))for p in h.glob('install-*/source-modes-before.json'))}))
""".replace('HOME', repr(home)).replace('ROOT', repr('/var/www/svs-laravel/current' if env == 'dev' else '/home/runcloud/webapps/ClubUnio' + env.capitalize())).replace('USER', repr('www-data' if env == 'dev' else 'clubunio-' + env))
        result = COMMON['remote']('admin@svs-pi-server' if env == 'dev' else 'root@vps.clubunio.com', code, sudo=env == 'dev')
        assert result['source_commit'] == manifest['source_commit'] and result['hashes'] == manifest['hashes'] and all(result['readable'].values()) and result['protected_configuration_unchanged']
        http = {}
        origins = [origin, 'https://my.svsissach.ch'] if env == 'prod' else [origin]
        for base in origins:
            for suffix, expected in [('/up',200),('/platform/ai',302),('/platform/tenants/'+str(manifest['tenant_id'])+'/ai-billing',302),('/css/clubunio-ai-workspace.css',200)]:
                # Customer domains deliberately reject platform administration
                # before authentication; verify that boundary stays closed.
                if base != origin and suffix.startswith('/platform/'):
                    expected = 404
                request = urllib.request.Request(base + suffix, headers={'User-Agent': 'ClubUnio-release-readiness'})
                try:
                    response = urllib.request.build_opener(NoRedirect()).open(request, timeout=30)
                    status = response.status
                    body=response.read()
                    if suffix.endswith('.css'): assert hashlib.sha256(body).hexdigest()==manifest['hashes']['public/css/clubunio-ai-workspace.css']
                    response.close()
                except urllib.error.HTTPError as error:
                    status = error.code
                    error.close()
                assert status == expected, 'Unexpected public readiness status'
                http[base + suffix] = status
        result.update(https=http, business_writes=0, browser_visual_status='pending_authenticated_session')
        (OUT / (env + '-postcheck.json')).write_text(json.dumps(result, indent=2) + '\n')
        print(json.dumps({'target': env, 'hashes_and_read_access_verified': True, 'https': http, 'configuration_unchanged': True}))
    if 'prod' not in selected: return
    code = """from pathlib import Path
import hashlib,json,subprocess
h=Path('/root/clubunio-releases/ai-platform-prod-20261210');p=json.loads((h/'plan.json').read_text());a=json.loads((h/'gate-apply.json').read_text());proof_path=Path(a['private_proof']);proof=json.loads(proof_path.read_text());activation=json.loads((proof_path.parent/'activated.json').read_text());cleanup=json.loads((proof_path.parent/'cleanup.json').read_text())
assert activation['status']=='activated' and activation['proof_sha256']==hashlib.sha256(proof_path.read_bytes()).hexdigest() and cleanup['pending']==[]
q="SELECT count(*) FROM pg_database WHERE left(datname,length('clubunio_ai_platform_qa_'))='clubunio_ai_platform_qa_'"
copies=int(subprocess.check_output(['runuser','-u','postgres','--','psql','-X','-qAt','-d','postgres','-c',q]).strip());assert copies==0
owner=json.loads((h/'installed.json').read_text())
timer=subprocess.run(['systemctl','is-active','--quiet','clubunio-svs-production.timer'],capture_output=True).returncode==0
cron=b'clubunio-svs-production'in subprocess.run(['crontab','-l'],capture_output=True).stdout
ledger=int(subprocess.check_output(['runuser','-u','postgres','--','psql','-X','-qAt','-d','clubunio_prod','-c','select coalesce(max(id),0)from migration_control.svs_runs']).strip())
assert not timer and not cron and ledger==owner['normal_importer']['live_ledger_id'],'Normal source importer state changed'
owner['normal_importer_readback']={'normal_timer_active':timer,'normal_cron_present':cron,'live_ledger_id':ledger}
print(json.dumps({'release_id':p['release_id'],'source_commit':p['source_commit'],'gate_status':proof['status'],'deployment_status':activation['status'],'schema_sha256':proof['schema_sha256'],'native_checks':proof['native_checks'],'changed_tables':proof.get('changed_tables'),'repeat_writes':proof.get('repeat_writes'),'live_delta_writes':proof['live_writes'],'merge_on_copy':proof.get('merge'),'owner':owner,'cleanup_pending':cleanup['pending'],'remaining_ai_copy_databases':copies}))
"""
    proof = COMMON['remote']('root@vps.clubunio.com', code)
    assert proof['gate_status'] == 'passed' and (proof['changed_tables'] == [] if proof['changed_tables'] is not None else proof['repeat_writes'] == 0) and not proof['live_delta_writes']
    (OUT / 'prod-release-proof.json').write_text(json.dumps(proof, indent=2) + '\n')
    print(json.dumps(proof, indent=2))


if __name__ == '__main__':
    main()

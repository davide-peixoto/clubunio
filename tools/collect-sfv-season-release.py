"""Collect nonpersonal deployment receipts, HTTP contracts and scoped planner results."""
import json
from pathlib import Path
import runpy
import subprocess
import sys

ROOT = Path(__file__).resolve().parents[1]
remote = runpy.run_path(str(ROOT / 'tools/onboarding-runtime-inspect.py'))['remote']
EVIDENCE = ROOT / 'deploy/evidence/sfv-season-release-20261207'


def main():
    assert sys.argv[1:] in [[], ['--run-planning']]
    if sys.argv[1:]:
        result = remote('root@vps.clubunio.com', r'''
import subprocess,json,time
unit='clubunio-prod-svs-planning.service'
definition=subprocess.run(['systemctl','show',unit,'-p','ExecStart','-p','User','-p','WorkingDirectory'],capture_output=True,text=True,check=True).stdout
assert 'User=clubunio-prod\n' in definition and 'WorkingDirectory=/home/runcloud/webapps/ClubUnioProd\n' in definition
assert 'clubunio:automatic-team-planning --all --limit=100 --without-notifications' in definition
active=subprocess.run(['systemctl','is-active',unit],capture_output=True,text=True).stdout.strip()
if active not in ['active','activating']:
 subprocess.run(['systemctl','start',unit],check=True,capture_output=True)
else:
 for attempt in range(120):
  time.sleep(.5)
  if subprocess.run(['systemctl','is-active',unit],capture_output=True,text=True).stdout.strip() not in ['active','activating']:break
 else:raise RuntimeError('Existing planner still running; no parallel run started')
log=subprocess.run(['journalctl','-u',unit,'-n','50','--no-pager','-o','cat'],capture_output=True,text=True,check=True).stdout
rows=[]
for line in log.splitlines():
 try:r=json.loads(line)
 except ValueError:continue
 if isinstance(r,dict)and'processed'in r:rows.append(r)
assert rows,'Planner receipt missing'
latest=rows[-1];assert latest.get('failed')==0,'Planner reported failed teams'
print(json.dumps({k:latest[k]for k in ['processed','failed','created','updated','unchanged','protected','review']}))
''', timeout=180)
        (EVIDENCE / 'prod-planning-run.json').write_text(json.dumps(result, indent=2)+'\n')
    result = remote('root@vps.clubunio.com', r'''
from pathlib import Path
import subprocess,json,hashlib
h=Path('/root/clubunio-releases/sfv-season-release-20261207');gate=json.loads((h/'gate-apply.json').read_text());proof=json.loads(Path(gate['private_proof']).read_text())
receipts=sorted(Path('/root/clubunio-releases').glob('sfv-season-20261207-prod-*/complete.json'),key=lambda p:p.stat().st_mtime)
receipt=json.loads(receipts[-1].read_text());m=json.loads((h/'payload-prod.json').read_text());assert receipt['source_commit']==m['source_commit']
app=Path('/home/runcloud/webapps/ClubUnioProd');assert all(hashlib.sha256((app/n).read_bytes()).hexdigest()==v for n,v in receipt['hashes'].items())
runtime=json.loads(Path('/root/clubunio-svs-production/native-release-state.json').read_text())['runtime'];assert all(hashlib.sha256((app/n).read_bytes()).hexdigest()==v for n,v in runtime.items())
q="""BEGIN READ ONLY; SELECT json_build_object('samples',(SELECT json_agg(x) FROM (SELECT s.match_id,ts.id AS team_season_id,(SELECT count(*) FROM clubunio.team_events e WHERE e.tenant_id=12 AND e.team_season_id=ts.id AND e.sfv_match_id=s.match_id AND e.deleted_at IS NULL) AS events FROM clubunio.sfv_schedule s JOIN clubunio.teams t ON t.tenant_id=12 AND(t.sfv_team_id=s.team_a_id OR t.sfv_team_id=s.team_b_id) JOIN clubunio.team_seasons ts ON ts.tenant_id=12 AND ts.team_id=t.id WHERE s.tenant_id=12 AND ((s.match_id=4410294 AND ts.id=821)OR(s.match_id=4415857 AND ts.id=835)))x),'copy_databases',(SELECT count(*) FROM pg_database WHERE datname LIKE 'clubunio_sfv_qa_%'));ROLLBACK;"""
r=subprocess.run(['runuser','-u','postgres','--','psql','-X','-qAt','-v','ON_ERROR_STOP=1','-d','clubunio_prod'],input=q,capture_output=True,text=True,check=True)
native=json.loads(r.stdout);assert native['copy_databases']==0
summary={k:proof[k]for k in ['status','source_commit','schema_sha256','merge','repeat_writes','native_checks','live_writes','runtime_baseline_mismatches','changed_tables'] if k in proof}
print(json.dumps({'prod_receipt':receipt,'gate':gate,'copy_summary':summary,'samples':native['samples'],'temporary_copies_remaining':native['copy_databases']}))
''')
    for env, origin in [('dev', 'https://dev.clubunio.ch'), ('stage', 'https://stage.clubunio.com'), ('prod', 'https://app.clubunio.com')]:
        checks = {}
        for path, expected in [('/up', 200), ('/api/mobile/v1/clubs/12/planning/federation-matches', 401)]:
            status = int(subprocess.check_output(['curl.exe', '--max-time', '30', '-sS', '-o', 'NUL', '-w', '%{http_code}', origin+path]).decode())
            assert status == expected, (env, path, status)
            checks[path] = status
        result.setdefault('https', {})[env] = checks
    (EVIDENCE / 'live-verification.json').write_text(json.dumps(result, indent=2)+'\n', encoding='utf-8')
    print(json.dumps(result))


if __name__ == '__main__':
    main()

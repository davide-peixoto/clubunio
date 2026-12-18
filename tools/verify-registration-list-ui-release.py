"""Read-only postchecks for native registration UI hashes, access and public HTTPS."""
import json
from pathlib import Path
import runpy
import urllib.error
import urllib.request

ROOT = Path(__file__).resolve().parents[1]
COMMON = runpy.run_path(str(ROOT / 'tools/main-runtime-promotion.py'))
WORK = ROOT / 'storage/app/private/registration-list-ui-20261210'
OUT = ROOT / 'deploy/evidence/registration-list-ui-20261210'


class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, request, response, code, message, headers, newurl):
        return None


def main():
    OUT.mkdir(parents=True, exist_ok=True)
    for env, origin in [('dev', 'https://dev.clubunio.ch'), ('stage', 'https://stage.clubunio.com'), ('prod', 'https://app.clubunio.com')]:
        manifest = json.loads((WORK / (env + '-payload.json')).read_text())
        home = '/root/clubunio-releases/registration-list-ui-' + env + '-20261210'
        code = """from pathlib import Path
import hashlib,json,subprocess
h=Path(HOME);m=json.loads((h/'payload.json').read_text());r=Path(ROOT).resolve();user=USER
sha=lambda p:hashlib.sha256(p.read_bytes()).hexdigest()if p.is_file()else None
readable={n:subprocess.run(['runuser','-u',user,'--','test','-r',str(r/n)],capture_output=True).returncode==0 for n in m['files']}
installed=json.loads((h/'installed.json').read_text())
print(json.dumps({'target':m['target'],'source_commit':installed['source_commit'],'hashes':{n:sha(r/n)for n in m['files']},'readable':readable,'protected_configuration_unchanged':all(sha(r/n)==v for n,v in m['protected'].items()),'earlier_selected_source_repairs':sum(len(json.loads(p.read_text()))for p in h.glob('install-*/source-modes-before.json'))}))
""".replace('HOME', repr(home)).replace('ROOT', repr('/var/www/svs-laravel/current' if env == 'dev' else '/home/runcloud/webapps/ClubUnio' + env.capitalize())).replace('USER', repr('www-data' if env == 'dev' else 'clubunio-' + env))
        result = COMMON['remote']('admin@svs-pi-server' if env == 'dev' else 'root@vps.clubunio.com', code, sudo=env == 'dev')
        assert result['hashes'] == manifest['hashes'] and all(result['readable'].values()) and result['protected_configuration_unchanged']
        http = {}
        origins = [origin, 'https://my.svsissach.ch'] if env == 'prod' else [origin]
        for base in origins:
            for suffix, expected in [('/up', 200), ('/registrations', 302)]:
                request = urllib.request.Request(base + suffix, headers={'User-Agent': 'ClubUnio-release-readiness'})
                try:
                    response = urllib.request.build_opener(NoRedirect()).open(request, timeout=30)
                    status = response.status
                    response.close()
                except urllib.error.HTTPError as error:
                    status = error.code
                    error.close()
                assert status == expected, 'Unexpected public readiness status'
                http[base + suffix] = status
        result.update(https=http, business_writes=0, browser_visual_status='pending_authenticated_session')
        (OUT / (env + '-postcheck.json')).write_text(json.dumps(result, indent=2) + '\n')
        print(json.dumps({'target': env, 'hashes_and_read_access_verified': True, 'https': http, 'configuration_unchanged': True}))
    code = """from pathlib import Path
import hashlib,json,subprocess
h=Path('/root/clubunio-releases/registration-list-ui-prod-20261210');p=json.loads((h/'plan.json').read_text());a=json.loads((h/'gate-apply.json').read_text());proof_path=Path(a['private_proof']);proof=json.loads(proof_path.read_text());activation=json.loads((proof_path.parent/'activated.json').read_text());cleanup=json.loads((proof_path.parent/'cleanup.json').read_text())
assert activation['status']=='activated' and activation['proof_sha256']==hashlib.sha256(proof_path.read_bytes()).hexdigest() and cleanup['pending']==[]
q="SELECT count(*) FROM pg_database WHERE left(datname,length('clubunio_registration_ui_qa_'))='clubunio_registration_ui_qa_'"
copies=int(subprocess.check_output(['runuser','-u','postgres','--','psql','-X','-qAt','-d','postgres','-c',q]).strip());assert copies==0
owner=json.loads((h/'installed.json').read_text())
print(json.dumps({'release_id':p['release_id'],'source_commit':p['source_commit'],'gate_status':proof['status'],'deployment_status':activation['status'],'schema_sha256':proof['schema_sha256'],'native_checks':proof['native_checks'],'changed_tables':proof.get('changed_tables'),'repeat_writes':proof.get('repeat_writes'),'live_delta_writes':proof['live_writes'],'merge_on_copy':proof.get('merge'),'owner':owner,'cleanup_pending':cleanup['pending'],'remaining_ui_copy_databases':copies}))
"""
    proof = COMMON['remote']('root@vps.clubunio.com', code)
    assert proof['gate_status'] == 'passed' and (proof['changed_tables'] == [] if proof['changed_tables'] is not None else proof['repeat_writes'] == 0) and not proof['live_delta_writes']
    (OUT / 'prod-release-proof.json').write_text(json.dumps(proof, indent=2) + '\n')
    print(json.dumps(proof, indent=2))


if __name__ == '__main__':
    main()

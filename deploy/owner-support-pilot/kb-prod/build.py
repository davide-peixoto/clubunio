"""Build and stage a sealed KB candidate from an immutable Git tree. Never activates it."""
import argparse
import base64
import hashlib
import json
from pathlib import Path
import re
import shlex
import subprocess
import sys
import uuid

BASE = 'e988b20baa9fc0314c517d6cdd4fe598c9dbc15f'
PILOT = 'deploy/owner-support-pilot/'
GATE = '/root/clubunio-svs-production/release-gate/prod-release-svs-gate.py'
GATE_SHA = 'c9fd3e876f3600a20f167adbca0da48d6a1c4429b25f1cc451f711b4b556109e'
CONTROLLER = 'app/ClubUnio/Http/SupportCenterController.php'
VIEW = 'resources/views/clubunio/support/'
PLATFORM = VIEW+'platform-center.blade.php'
ORIGINAL = {
    'public/js/clubunio-support.js':'e76c44b8e79c554d911cf9e7b93e8faf15a7ab36727a43428ae4443a0872da81',
    VIEW+'center.blade.php':'bd477fcd0100aa0f575b5e028eb442527e508ecf0045ffa2942635eeb079a94d',
    PLATFORM:'9013d870713b61039f33b12e0620dd6f9f9caf1827818d0dc5bc57baaf511340',
    CONTROLLER:'6a3d3b6e7cbef184ea7145f18aa4e9d403f42c44538c950571ad8311aa8d935c',
}
NEW = {
    'app/ClubUnio/Services/ClubKnowledge.php':CONTROLLER,
    'app/ClubUnio/Services/ClubKnowledgeAnswer.php':CONTROLLER,
    'lang/de/club_knowledge.php':'lang/de/support.php',
    'lang/en/club_knowledge.php':'lang/en/support.php',
    VIEW+'club-knowledge.blade.php':PLATFORM,
}
# Remove only these known DEV/Stage additions in the fixed predecessor.
# Reconstruct and verify the PROD preimages as well as the final patch.
PROD = {
    CONTROLLER:[
        (57,65,b''),
        (152,154,b"                            'audience' => 'platform', 'source_id' => $ticket->id, 'subject' => $title]);\n"),
        (217,218,b"                ? 'nullable|in:tickets,knowledge,assistant' : 'nullable|in:tickets,knowledge,assistant,create,editorial'] : []));\n"),
        (229,233,b''),(297,308,b'')],
    PLATFORM:[(5,8,b''),(23,26,b''),(75,77,b''),(78,81,b'')],
}


def require(ok, message):
    if not ok:
        raise RuntimeError(message)


def git(commit, name):
    return subprocess.check_output(['git','show',commit+':'+name])


def sha(value):
    return hashlib.sha256(value).hexdigest()


def native(name, value):
    def normalized(data):
        return data.replace(b'\r\n',b'\n').replace(b'clubora.',b'clubunio.').replace(b'clubora_',b'clubunio_')
    value = normalized(value)
    if name in ORIGINAL:
        base = normalized(git(BASE,name))
        lines = base.splitlines(keepends=True)
        for start,end,replacement in PROD.get(name,[]):
            pilot = b''.join(lines[start:end])
            require(value.count(pilot)==base.count(pilot)==1,'Unexpected pilot context '+name)
            value = value.replace(pilot,replacement)
            base = base.replace(pilot,replacement)
        require(sha(base)==ORIGINAL[name],'Native baseline mismatch '+name)
    if name in PROD:
        require(not re.search(rb'PlatformWiki|SupportWikiReleases|SupportPilotAssignment|PlatformSupportMetrics|platform-dashboard|platform-wiki',value),
                'Pilot dependency in PROD patch')
    return value


def ddl(schema, seed, state):
    require(state in ('pending','published'), 'Unknown status')
    require('__APP_ROLE__' in schema and 'INSERT INTO' in seed.upper(),'Missing DDL or seed')
    sql = """BEGIN;
SET LOCAL lock_timeout='5s';
DO $guard$
BEGIN
 IF current_database() <> 'clubunio_prod' OR NOT EXISTS (
 SELECT 1 FROM clubunio.tenants WHERE id=12 AND slug='sv-sissach' AND name='SV Sissach')
 THEN RAISE EXCEPTION 'KB target mismatch'; END IF;
END $guard$;
SELECT 'clubunio_' || 'prod_app' AS runtime_role \\gset
SET LOCAL ROLE userunio;
"""
    sql += schema.replace('__APP_ROLE__',':"runtime_role"') + '\n' + seed + '\n'
    sql += """DO $verify$
BEGIN
 IF (SELECT count(*) FROM clubunio.club_knowledge_articles) <> 6
 OR (SELECT count(*) FROM clubunio.club_knowledge_articles WHERE tenant_id=12 AND state='__KB_STATE__' AND release_ref IS NOT NULL AND locale='de') <> 3
 OR (SELECT count(*) FROM clubunio.club_knowledge_articles WHERE tenant_id=12 AND state='__KB_STATE__' AND release_ref IS NOT NULL AND locale='en') <> 3
 OR EXISTS (SELECT 1 FROM clubunio.club_knowledge_categories WHERE tenant_id<>12)
 OR has_column_privilege('clubunio_' || 'prod_app','clubunio.club_knowledge_articles','release_ref','INSERT')
 THEN RAISE EXCEPTION 'Unexpected KB visibility or grant'; END IF;
END $verify$;
COMMIT;
"""
    require(sql.count('clubunio_prod')==1, 'Unexpected literal PROD identifier')
    return sql.replace('__KB_STATE__',state).encode('utf8')


STAGE = """
import base64,hashlib,json,os,socket,subprocess,sys
from pathlib import Path
os.umask(0o077)
meta=json.load(sys.stdin)
if os.getuid()!=0 or socket.getfqdn()!='vps.clubunio.com': raise RuntimeError('Wrong target')
home=Path('/root/clubunio-releases')/('kb-'+meta['release_id'])
home.mkdir(mode=0o700)
def digest(p):
    return hashlib.sha256(p.read_bytes()).hexdigest()
artifacts={}
for name,encoded in meta['files'].items():
    if Path(name).name!=name: raise ValueError('Unexpected name')
    dest=home/name
    dest.write_bytes(base64.b64decode(encoded))
    artifacts[str(dest)]=digest(dest)
gate=Path(meta['gate'])
if digest(gate)!=meta['gate_sha256']: raise RuntimeError('Unreviewed gate')
state=json.loads(Path('/root/clubunio-svs-production/native-release-state.json').read_text())
runtime=state['runtime']
manifest=json.loads((home/'manifest.json').read_text())
for name,value in runtime.items():
    if digest(Path('/home/runcloud/webapps/ClubUnioProd')/name)!=value: raise RuntimeError('Protected runtime drift')
    if name in manifest: runtime[name]=manifest[name]['after']
plan=dict(version=2,target='clubunio_prod',source_commit=meta['commit'],release_id=meta['release_id'],
          gate_sha256=meta['gate_sha256'],expected_runtime=runtime,expected_data_changes=[],
          migration_sql=str(home/'copy.sql'),migration_live_sql=str(home/'live.sql'),artifacts=artifacts,
          commands=[['/usr/bin/python3',str(home/'owner.py'),'install']])
(home/'plan.json').write_text(json.dumps(plan,indent=2))
subprocess.run(['/usr/bin/python3',str(home/'owner.py'),'preflight'],check=True)
print(str(home/'plan.json'))
"""


def main():
    parser = argparse.ArgumentParser()
    parser.add_argument('commit')
    parser.add_argument('--stage',action='store_true')
    args = parser.parse_args()
    require(re.fullmatch('[0-9a-f]{40}',args.commit),'Full Git commit required')
    read = lambda name: git(args.commit,name)
    files,manifest = {},{}
    for name in [*NEW,*ORIGINAL]:
        content = native(name,read(name))
        blob = 'candidate-'+str(len(files))
        files[blob] = content
        manifest[name] = dict(file=blob,before=ORIGINAL.get(name),after=sha(content),template=NEW.get(name,name))
    for name in ['build.py','owner.py','probe.php']:
        data = read(PILOT+'kb-prod/'+name)
        require(data == Path(__file__).with_name(name).read_bytes().replace(b'\r\n',b'\n'),'Uncommitted release tool '+name)
        files[name] = data
    files['manifest.json'] = json.dumps(manifest,indent=2).encode()
    # The checked-in generator and source texts must be the exact versions in the candidate commit.
    for name in ['knowledge-seed.py','guides/guides.json']:
        require(read(PILOT+name)==Path(PILOT+name).read_bytes().replace(b'\r\n',b'\n'),'Changed seed source')
    seed = subprocess.check_output([sys.executable,'-B',PILOT+'knowledge-seed.py','prod']).decode('utf8')
    state = 'published' if seed.count("'published','svs-")==6 else 'pending'
    require(seed.count("'"+state+"','svs-")==6, 'Review seed publication choice')
    files['expected'] = state.encode()
    files['live.sql'] = ddl(read(PILOT+'knowledge.sql').decode('utf8'),seed,state)
    files['copy.sql'] = files['live.sql'].replace(b'clubunio_prod',b'__CLUBUNIO_REHEARSAL_DATABASE__')
    print('files',len(manifest),'manifest',sha(files['manifest.json']),'DDL',sha(files['live.sql']),flush=True)
    if args.stage:
        payload = dict(files={k:base64.b64encode(v).decode() for k,v in files.items()},commit=args.commit,
                       release_id=uuid.uuid4().hex,gate=GATE,gate_sha256=GATE_SHA)
        subprocess.run(['ssh','-o','BatchMode=yes','-o','StrictHostKeyChecking=yes','root@vps.clubunio.com',
                        'python3 -c '+shlex.quote(STAGE)],input=json.dumps(payload).encode(),check=True,timeout=180)


if __name__ == '__main__':
    main()

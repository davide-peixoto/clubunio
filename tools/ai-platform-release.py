"""Direct Windows transport for AI platform release; no normal source import."""
import base64
import hashlib
import json
from pathlib import Path
import runpy
import subprocess
import sys
import tempfile
import shlex
import io
import tarfile

ROOT = Path(__file__).resolve().parents[1]
WORK = ROOT / 'storage/app/private/ai-platform-20261210'
COMMON = runpy.run_path(str(ROOT / 'tools/main-runtime-promotion.py'))
remote, upload, SSH = COMMON['remote'], COMMON['upload'], COMMON['SSH']
NAMES = []
BASE = '51f2e0ee3891594e71bd79db78f73452b0ae4ded'
MIGRATIONS = ['2026_12_10_230000_tenant_ai_policies', '2026_12_10_230200_platform_ai_billing', '2026_12_10_230300_openai_costs']


def sha(content):
    return hashlib.sha256(content).hexdigest()


def committed_files(ref, names):
    # Read all selected blobs in two Git processes rather than spawning Git for
    # every file under a busy Windows pre-push run. Verify the actual Git blob
    # identity as well: export-subst/filter attributes cannot change our bytes.
    listing = subprocess.check_output(['git', 'ls-tree', '-r', '-z', ref, '--', *names], cwd=ROOT)
    objects = {}
    for entry in listing.split(b'\0'):
        if not entry:
            continue
        metadata, name = entry.split(b'\t', 1)
        mode, kind, identity = metadata.decode('ascii').split()
        path = name.decode('utf-8')
        assert path in names and mode in ['100644', '100755'] and kind == 'blob'
        objects[path] = identity
    if not objects:
        return {}
    archive = subprocess.check_output(['git', 'archive', '--format=tar', ref, '--', *objects], cwd=ROOT)
    result = {}
    with tarfile.open(fileobj=io.BytesIO(archive)) as package:
        for name, identity in objects.items():
            entry = package.getmember(name)
            assert entry.isfile(), 'Selected Git path is not a regular file'
            data = package.extractfile(entry).read()
            digest = hashlib.sha1 if len(identity) == 40 else hashlib.sha256
            assert digest(b'blob ' + str(len(data)).encode('ascii') + b'\0' + data).hexdigest() == identity, 'Git export changed committed bytes'
            result[name] = data.replace(b'\r\n', b'\n')
    return result


def upload(host, home, files, sudo=False):
    # A length-bounded read avoids waiting for delayed SSH stdin EOF on Windows.
    # Verify the entire payload before atomically replacing a private artifact.
    for name, content in files.items():
        assert '/' not in name and '\\' not in name
        code = "from pathlib import Path;import sys,os,hashlib;os.umask(0o077);p=Path(" + repr(home) + ");p.mkdir(parents=True,exist_ok=True,mode=0o700);b=sys.stdin.buffer.read(" + str(len(content)) + ");assert len(b)==" + str(len(content)) + " and hashlib.sha256(b).hexdigest()==" + repr(sha(content)) + ";f=p/" + repr(name) + ";q=f.with_name(f.name+'.upload-next');assert not q.exists() and not f.is_symlink();q.write_bytes(b);q.chmod(0o600);q.replace(f)"
        subprocess.run(SSH + [host, ('sudo -n ' if sudo else '') + 'python3 -c ' + shlex.quote(code)],
                       input=content, capture_output=True, check=True, timeout=180)


def migration_sql(env):
    assert env in ['dev', 'stage', 'prod']
    sql = ["BEGIN; SET LOCAL lock_timeout='5s'; SET LOCAL statement_timeout='60s';",
           "DO $$ BEGIN IF current_database()<>'__CLUBUNIO_DATABASE__' OR current_user<>'postgres' THEN RAISE EXCEPTION 'Unexpected AI release migration target'; END IF; END $$;",
           "SELECT pg_advisory_xact_lock(hashtext('clubunio-ai-platform-release'));" ]
    for migration in MIGRATIONS:
        script = "require 'vendor/autoload.php';$m=require 'database/clubunio/" + migration + ".php';echo $m->sql();"
        ddl = subprocess.check_output(['php', '-r', script], cwd=ROOT).decode('utf-8')
        sql.append("DO $$ BEGIN IF NOT EXISTS (SELECT 1 FROM clubunio.migrations WHERE migration='" + migration + "') THEN\n" + ddl
                   + "\nINSERT INTO clubunio.migrations(migration,batch) SELECT '" + migration + "',coalesce(max(batch),0)+1 FROM clubunio.migrations; END IF; END $$;")
    tables = ['tenant_ai_policies', 'platform_ai_policies', 'platform_ai_tariffs', 'platform_ai_reconciliations', 'platform_ai_billing_previews', 'platform_ai_invoice_deliveries', 'platform_openai_costs_connection', 'platform_openai_cost_statements']
    sql.append("DO $$ DECLARE r text := 'clubunio_'||'" + env + "_app'; BEGIN\n")
    for table in tables:
        sql.append("EXECUTE format('GRANT SELECT,INSERT,UPDATE ON clubunio." + table + " TO %I',r);")
    for table in tables[2:5]:
        sql.append("EXECUTE format('GRANT USAGE,SELECT ON SEQUENCE clubunio." + table + "_id_seq TO %I',r);")
    for table in tables[6:]:
        sql.append("IF to_regclass('clubunio." + table + "_id_seq') IS NOT NULL THEN EXECUTE format('GRANT USAGE,SELECT ON SEQUENCE clubunio." + table + "_id_seq TO %I',r); END IF;")
    sql.append('END $$; COMMIT;')
    return '\n'.join(sql)


def main():
    global NAMES
    env, mode = sys.argv[1:3]
    assert env in ['dev', 'stage', 'prod'] and mode in ['inventory', 'prepare', 'qa', 'install', 'ddl', 'make', 'inspect', 'seal', 'check', 'apply']
    WORK.mkdir(parents=True, exist_ok=True)
    NAMES = json.loads((WORK / 'files.json').read_text())
    assert 1 <= len(NAMES) <= 80 and all(n.startswith(('app/', 'config/', 'resources/', 'lang/', 'database/clubunio/', 'routes/', 'public/')) and '..' not in Path(n).parts for n in NAMES)
    home = '/root/clubunio-releases/ai-platform-' + env + '-20261210'
    host = 'admin@svs-pi-server' if env == 'dev' else 'root@vps.clubunio.com'
    root = '/var/www/svs-laravel/current' if env == 'dev' else '/home/runcloud/webapps/ClubUnio' + env.capitalize()
    if mode == 'inventory':
        code = """from pathlib import Path
import base64,hashlib,json,subprocess
r=Path(ROOT).resolve();names=NAMES
protected={n:hashlib.sha256((r/n).read_bytes()).hexdigest()if(r/n).is_file()else None for n in ['.env','.env.postgresql.local','bootstrap/cache/config.php','composer.lock']}
units={}
if TARGET_ENV in ['stage','prod']:
 for suffix in ['service','timer']:
  name='clubunio-openai-costs-'+TARGET_ENV+'.'+suffix;p=Path('/etc/systemd/system')/name
  state=subprocess.run(['systemctl','is-enabled',name],capture_output=True,text=True)
  active=subprocess.run(['systemctl','is-active',name],capture_output=True,text=True)
  units[name]={'sha256':hashlib.sha256(p.read_bytes()).hexdigest()if p.is_file()else None,'is_symlink':p.is_symlink(),'enabled':state.stdout.strip(),'active':active.stdout.strip()}
print(json.dumps({'root':str(r),'files':{n:base64.b64encode((r/n).read_bytes()).decode()if(r/n).is_file()else None for n in names},'protected':protected,'cost_units_before':units}))
""".replace('ROOT', repr(root)).replace('NAMES', repr(NAMES)).replace('TARGET_ENV',repr(env))
        data = remote(host, code, sudo=env == 'dev')
        (WORK / (env + '-inventory.json')).write_text(json.dumps(data))
        print(json.dumps({'target': env, 'inventoried': True, 'files': {n: sha(base64.b64decode(b)) if b else None for n, b in data['files'].items()}}))
        return
    if mode == 'prepare':
        inventory = json.loads((WORK / (env + '-inventory.json')).read_text())
        commit = subprocess.check_output(['git', 'rev-parse', 'HEAD'], cwd=ROOT, text=True).strip()
        base = subprocess.check_output(['git', 'rev-parse', BASE + '^{commit}'], cwd=ROOT, text=True).strip()
        committed = committed_files(commit, NAMES)
        baseline = committed_files(base, NAMES)
        files, before = {}, {}
        for name in NAMES:
            working = (ROOT / name).read_bytes().replace(b'\r\n', b'\n')
            assert name in committed and working == committed[name], 'Commit selected runtime changes before preparing release: ' + name
            # Use the proven committed bytes, then apply the reviewed native
            # schema adapter. A dirty working tree cannot claim this commit.
            content = committed[name].replace(b'clubora.', b'clubunio.')
            native = base64.b64decode(inventory['files'][name]) if inventory['files'][name] else None
            before[name] = sha(native) if native is not None else None
            if native is not None and native.replace(b'\r\n', b'\n') != content:
                assert name in baseline, 'Existing untracked native file requires explicit review: ' + name
                previous = baseline[name].replace(b'clubora.', b'clubunio.')
                if name == 'app/ClubUnio/Mobile/MobileController.php' and b'app(MobilePushReady::class)->available($r, registration: true)' in native:
                    # Stage/PROD registration-aware push readiness is a native
                    # operational adapter; AI capabilities must preserve it.
                    marker = b'app(MobilePushReady::class)->available($r)'
                    native_marker = b'app(MobilePushReady::class)->available($r, registration: true)'
                    previous = previous.replace(marker, native_marker)
                    content = content.replace(marker, native_marker)
                # Preserve two inspected native rollout differences; this AI
                # package does not enable unrelated integration routes or
                # change the existing tenant stylesheet cache contract.
                if name == 'resources/views/clubunio/tenant-ai-settings.blade.php' and b'?v=20261123-1' in native:
                    previous = previous.replace(b'?v=20261123-2', b'?v=20261123-1')
                    content = content.replace(b'?v=20261123-2', b'?v=20261123-1')
                if name == 'routes/clubunio-platform.php':
                    addition = b"require __DIR__.'/clubunio-platform-ai.php';\n"
                    anchor = b"require __DIR__.'/clubunio-platform-provisioning.php';\n"
                    assert content.replace(addition, b'') == previous, 'Additional route changes require review'
                    previous = native.replace(b'\r\n', b'\n')
                    assert previous.count(anchor) == 1 and addition not in previous
                    content = previous.replace(anchor, anchor + addition)
                if native.replace(b'\r\n', b'\n') == previous:
                    files[name] = content
                    continue
                with tempfile.TemporaryDirectory(dir=WORK) as folder:
                    paths = [Path(folder) / n for n in ['native', 'base', 'candidate']]
                    for path, data in zip(paths, [native.replace(b'\r\n', b'\n'), previous, content]):
                        path.write_bytes(data)
                    result = subprocess.run(['git', 'merge-file', '-p', *map(str, paths)], capture_output=True, cwd=ROOT)
                    if result.returncode:
                        (WORK / (env + '-merge-conflict.txt')).write_bytes(result.stdout)
                        raise RuntimeError('Native AI differences require explicit review: ' + name)
                    content = result.stdout
            files[name] = content
        manifest = {'target': env, 'source_commit': commit, 'base_commit': base, 'tenant_id': {'dev': 4, 'stage': 3, 'prod': 12}[env],
                    'files': {n: base64.b64encode(b).decode() for n, b in files.items()},
                    'hashes': {n: sha(b) for n, b in files.items()}, 'before': before, 'protected': inventory['protected'],
                    'ddl': migration_sql(env)}
        manifest.update(cost_units={}, cost_unit_hashes={}, cost_units_before=inventory.get('cost_units_before', {}))
        if env in ['stage', 'prod']:
            template_names = ['deploy/ai-platform/cost-sync.service', 'deploy/ai-platform/cost-sync.timer']
            templates = committed_files(commit, template_names)
            assert set(templates) == set(template_names), 'Commit the dedicated cost unit templates first'
            for template in template_names:
                assert (ROOT/template).read_bytes().replace(b'\r\n', b'\n') == templates[template], 'Dirty cost unit template'
                text = templates[template].decode('utf-8')
                for token, value in {'ENV':env, 'USER':'clubunio-'+env, 'ROOT':root, 'PHP':'/RunCloud/Packages/php83rc/bin/php'}.items():
                    text = text.replace('{{'+token+'}}', value)
                assert '{{' not in text
                unit = 'clubunio-openai-costs-'+env+'.'+template.rsplit('.',1)[1]
                manifest['cost_units'][unit] = text
                manifest['cost_unit_hashes'][unit] = sha(text.encode('utf-8'))
            assert set(manifest['cost_units_before']) == set(manifest['cost_units'])
        if env == 'prod':
            source = json.loads(Path(r'C:\SVS-Private\clubunio-releases\ai-platform-20261210\legacy-vector-private.json').read_text())
            manifest['legacy_vector'] = {'remote_id': source['source_store_id'], 'source_key_sha256': source['source_key_sha256'],
                'expected_completed_files': 293, 'name': 'SV Sissach - bestehende Trainingsunterlagen', 'purpose': 'training'}
        payload = json.dumps(manifest, indent=2).encode()
        (WORK / (env + '-payload.json')).write_bytes(payload)
        parts = {'payload.json': payload, 'owner.py': (ROOT / 'deploy/ai-platform/owner.py').read_bytes(),
                 'qa.php': (ROOT / 'deploy/ai-platform/qa.php').read_bytes()}
        parts.update({name: text.encode('utf-8') for name, text in manifest['cost_units'].items()})
        upload(host, home, parts, sudo=env == 'dev')
        if env == 'dev':
            upload('root@vps.clubunio.com', home, parts)
            code = """from pathlib import Path
import io,tarfile,sys
r=Path('/var/www/svs-laravel/current').resolve();b=io.BytesIO()
with tarfile.open(fileobj=b,mode='w:gz')as t:
 for n in ['app','config','routes','resources','lang','database','bootstrap/app.php','bootstrap/providers.php','bootstrap/cache/config.php','composer.json','composer.lock']:
  t.add(r/n,arcname=n)
 for n in PUBLIC_NATIVE:
  if(r/n).is_file():t.add(r/n,arcname=n)
sys.stdout.buffer.write(b.getvalue())
""".replace('PUBLIC_NATIVE',repr(sorted(set([n for n in NAMES if n.startswith('public/')]+['public/css/clubunio-owner.css','public/js/clubunio-owner.js']))))
            archive = subprocess.run(SSH + [host, 'sudo -n python3 -'], input=code.encode(), capture_output=True, check=True, timeout=180).stdout
            upload('root@vps.clubunio.com', home, {'native.tar.gz': archive})
            remote('root@vps.clubunio.com', "from pathlib import Path;import tarfile,json,uuid;p=Path(" + repr(home) + ");d=p/'native';assert not d.is_symlink();\nif d.exists():\n assert d.is_dir() and (d/'bootstrap/app.php').is_file();d.rename(p/('native-before-'+uuid.uuid4().hex))\nd.mkdir(mode=0o700);t=tarfile.open(p/'native.tar.gz');assert all(not Path(x.name).is_absolute() and '..' not in Path(x.name).parts and (x.isfile()or x.isdir())for x in t);t.extractall(d,filter='data');print(json.dumps(True))")
        print(json.dumps({'target': env, 'prepared': True, 'source_commit': commit, 'files': len(files), 'payload_sha256': sha(payload)}))
        return
    if mode in ['qa', 'install', 'ddl']:
        assert not (env == 'prod' and mode == 'install'), 'PROD must use the gate'
        manifest = json.loads((WORK / (env + '-payload.json')).read_text())
        assert set(manifest['files']) == set(NAMES), 'Runtime scope changed; refresh inventory and prepare before QA or deployment'
        pin = sha((WORK / (env + '-payload.json')).read_bytes())
        destination = 'root@vps.clubunio.com' if mode in ['qa', 'ddl'] else host
        if mode == 'qa':
            helpers = {'owner.py': (ROOT / 'deploy/ai-platform/owner.py').read_bytes(),
                       'qa.php': (ROOT / 'deploy/ai-platform/qa.php').read_bytes()}
            upload(destination, home, helpers)
            if env == 'dev':
                upload(host, home, helpers, sudo=True)
        code = """from pathlib import Path
import subprocess,json
h=Path(HOME);r=subprocess.run(['/usr/bin/python3',str(h/'owner.py'),MODE,ENV,str(h/'payload.json'),PIN],capture_output=True);(h/(MODE+'-private.log')).write_bytes(r.stdout+r.stderr)
assert r.returncode==0,'UI release stopped; inspect private diagnostic'
d=json.loads(r.stdout);print(json.dumps(d))
""".replace('HOME', repr(home)).replace('MODE', repr(mode)).replace('ENV', repr(env)).replace('PIN', repr(pin))
        result = remote(destination, code, sudo=env == 'dev' and mode == 'install', timeout=1800)
        if env == 'dev' and mode == 'qa':
            upload(host, home, {'qa-proof.json': json.dumps(result).encode()}, sudo=True)
    else:
        assert env == 'prod'
        if mode == 'make':
            code = """from pathlib import Path
import hashlib,json,datetime,uuid
h=Path(HOME);r=Path('/root/clubunio-svs-production');a=Path('/home/runcloud/webapps/ClubUnioProd');s=lambda p:hashlib.sha256(p.read_bytes()).hexdigest()
m=json.loads((h/'payload.json').read_text());q=json.loads((h/'qa-proof.json').read_text());assert q['payload_sha256']==s(h/'payload.json')and q['checks']>=25 and q['rolled_back']
runtime=json.loads((r/'runtime-files.json').read_text());assert all(s(a/n)==v for n,v in runtime.items()),'Unreviewed import-runtime drift'
snapshots=sorted((r/'runs').glob('*/source/manifest.json'),key=lambda p:p.stat().st_mtime,reverse=True)
snapshot=next(p for p in snapshots if 0<=(datetime.datetime.now(datetime.timezone.utc)-datetime.datetime.fromisoformat(json.loads(p.read_text())['completed_utc'])).total_seconds()<10800)
live=m['ddl'].replace('__CLUBUNIO_DATABASE__','clubunio_prod');(h/'migration-live.sql').write_text(live);(h/'migration-copy.sql').write_text(live.replace('clubunio_prod','__CLUBUNIO_REHEARSAL_DATABASE__'))
artifacts=[h/n for n in ['payload.json','qa-proof.json','owner.py','qa.php','migration-live.sql','migration-copy.sql']+list(m.get('cost_units',{}))]
assert all(s(h/n)==m['cost_unit_hashes'][n]for n in m.get('cost_units',{}))
plan={'version':1,'release_id':uuid.uuid4().hex,'source_commit':m['source_commit'],'gate_sha256':s(r/'release-gate/prod-release-svs-gate.py'),'target':'clubunio_prod','direction':'phpmaker_prod_to_clubunio_prod','snapshot_dir':str(snapshot.parent),'migration_sql':str(h/'migration-copy.sql'),'migration_live_sql':str(h/'migration-live.sql'),'expected_runtime':{n:m['hashes'].get(n,v)for n,v in runtime.items()},'artifacts':{str(p):s(p)for p in artifacts},'commands':[['/usr/bin/python3',str(h/'owner.py'),'install','prod',str(h/'payload.json'),s(h/'payload.json')]]}
(h/'plan.json').write_text(json.dumps(plan,indent=2));print(json.dumps({'prepared':True,'release_id':plan['release_id'],'snapshot_utc':json.loads(snapshot.read_text())['completed_utc']}))
"""
        elif mode == 'seal':
            code = """from pathlib import Path
import json
h=Path(HOME);d=json.loads((h/'gate-inspect.json').read_text());p=Path(d['private_proof']).parent
before=json.loads((p/'schema-before.json').read_text());after=json.loads((p/'schema-candidate.json').read_text())
old={(c['table_name'],c['column_name']):c for c in before['columns']};new={(c['table_name'],c['column_name']):c for c in after['columns']}
assert all(new.get(k)==v for k,v in old.items()),'An existing column changed'
tables={'tenant_ai_policies','platform_ai_policies','platform_ai_tariffs','platform_ai_reconciliations','platform_ai_billing_previews','platform_ai_invoice_deliveries','platform_openai_costs_connection','platform_openai_cost_statements'}
added=set(new)-set(old);assert all(t in tables or(t=='tenant_ai_usage'and c in ['feature','actor_id'])for t,c in added),'Unrelated schema addition'
assert tables.issubset({t for t,c in new}) and {('tenant_ai_usage','feature'),('tenant_ai_usage','actor_id')}.issubset(new),'Incomplete AI schema'
expected_migrations={'2026_12_10_230000_tenant_ai_policies','2026_12_10_230200_platform_ai_billing','2026_12_10_230300_openai_costs'}
assert set(after['migrations'])-set(before['migrations'])<=expected_migrations and expected_migrations.issubset(after['migrations'])
assert before['functions']==after['functions'] and before['triggers']==after['triggers']
for category in ['constraints','indexes']:
 assert all(x in after[category]for x in before[category]),'Existing constraints or indexes changed'
 assert all(x.get('tab',x.get('tablename'))in tables for x in after[category]if x not in before[category]),'Unrelated constraints or indexes added'
(h/'schema-review-private.json').write_text(json.dumps({'before':before,'candidate':after},indent=2))
plan=h/'plan.json';m=json.loads(plan.read_text());m['expected_schema_sha256']=d['schema_sha256'];plan.write_text(json.dumps(m,indent=2));print(json.dumps({'sealed':True,'schema_additions_reviewed':True,'schema_sha256':d['schema_sha256']}))
"""
        else:
            code = """from pathlib import Path
import subprocess,json
h=Path(HOME);r=subprocess.run(['/usr/bin/python3','/root/clubunio-svs-production/release-gate/prod-release-svs-gate.py',MODE,'--plan',str(h/'plan.json')],capture_output=True);(h/('gate-'+MODE+'-private.log')).write_bytes(r.stdout+r.stderr)
assert r.returncode==0,'PROD gate stopped; private diagnostic retained'
d=json.loads(r.stdout);(h/('gate-'+MODE+'.json')).write_text(json.dumps(d,indent=2));print(json.dumps(d))
""".replace('MODE', repr(mode))
        result = remote('root@vps.clubunio.com', code.replace('HOME', repr(home)), timeout=1800)
    public = {k: v for k, v in result.items() if k not in ['private_proof', 'snapshot_dir', 'command', 'ticket', 'permit']}
    out = ROOT / 'deploy/evidence/ai-platform-20261210'
    out.mkdir(parents=True, exist_ok=True)
    (out / (env + '-' + mode + '.json')).write_text(json.dumps(public, indent=2) + '\n')
    print(json.dumps(public, indent=2))


if __name__ == '__main__':
    main()

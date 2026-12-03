"""Build reviewed admissions deltas and a private PROD gate plan; never deploy.

snapshot performs SSH reads only. build/plan operate on local private artifacts.
Conflict resolutions must bind the native, base, feature and resolved hashes.
"""
import argparse
import base64
import datetime as dt
import hashlib
import json
import os
from pathlib import Path
import re
import runpy
import shlex
import shutil
import subprocess
import tempfile
import uuid

REPO = Path(__file__).resolve().parents[1]
OWNER = 'deploy/promote-admissions-20261203.py'
CLI = 'tools/admission-legacy-migration.php'
SERVICE = 'app/ClubUnio/Services/AdmissionLegacyMigrationService.php'
PROTECTED = ['.env', '.env.postgresql.local', 'bootstrap/cache/config.php', 'composer.lock']
MIGRATIONS = ['2026_12_03_020000_registration_process',
              '2026_12_03_020010_admission_contributions',
              '2026_12_03_020020_admission_invoice_snapshots']
TABLES = ['registration_process_policies', 'registration_process_options',
          'registration_processes', 'registration_trials', 'registration_trial_feedback',
          'registration_process_events', 'admission_contribution_policies',
          'admission_contribution_terms']
TOKEN = '__CLUBUNIO_REHEARSAL_DATABASE__'
PHP = '/RunCloud/Packages/php83rc/bin/php'


def require(ok, message):
    if not ok:
        raise RuntimeError(message)


def digest(data):
    return hashlib.sha256(data).hexdigest()


def normalized(data):
    return data.replace(b'\r\n', b'\n').replace(b'clubora.', b'clubunio.')


def write_json(path, data):
    with path.open('x', encoding='utf-8') as f:
        json.dump(data, f, indent=2)
        f.write('\n')
    path.chmod(0o600)


def names():
    existing = runpy.run_path(str(REPO / 'tools/admission-build-release.py'))
    result = sorted(set(existing['MODIFIED'] + existing['NEW'] + [SERVICE, CLI]))
    require(all(safe_name(n) for n in result), 'Unsafe admissions allowlist')
    return result


def safe_name(name):
    p = Path(name)
    return (not p.is_absolute() and '..' not in p.parts and '\\' not in name
            and ':' not in name and name.startswith(('app/', 'database/clubunio/',
                'lang/', 'resources/views/', 'routes/', 'public/css/', 'tools/admission-')))


def git(*args):
    r = subprocess.run(['git', *args], cwd=REPO, capture_output=True)
    require(r.returncode == 0, 'Git input unavailable: ' + args[0])
    return r.stdout


def content(ref, name):
    r = subprocess.run(['git', 'show', ref + ':' + name], cwd=REPO, capture_output=True)
    return normalized(r.stdout) if r.returncode == 0 else None


def snapshot(args):
    output = Path(args.output).resolve()
    require(not output.exists() and output.parent.is_dir(), 'New private snapshot file required')
    # Only sources and hashes leave the server, never environment/configuration contents.
    code = '''import base64,datetime,hashlib,json,pathlib
env=ENV
r=pathlib.Path('/home/runcloud/webapps/ClubUnio'+env.capitalize())
def sha(p): return hashlib.sha256(p.read_bytes()).hexdigest() if p.is_file() else None
files={}
for n in NAMES:
 p=r/n
 if p.is_symlink() or not p.resolve().is_relative_to(r): raise RuntimeError('Unsafe native source')
 files[n]=base64.b64encode(p.read_bytes()).decode() if p.is_file() else None
out={'version':1,'target':env,'root':str(r),'captured_utc':datetime.datetime.now(datetime.timezone.utc).isoformat(),'files':files,'protected':{n:sha(r/n) for n in PROTECTED}}
if env=='prod':
 home=pathlib.Path('/root/clubunio-svs-production')
 runtime=json.loads((home/'runtime-files.json').read_text())
 out['expected_runtime']=runtime
 out['runtime_mismatches']=[n for n,h in runtime.items() if sha(r/n)!=h]
 out['gate_sha256']=sha(home/'release-gate/prod-release-svs-gate.py')
 snapshots=[]
 for p in (home/'runs').glob('*/source/manifest.json'):
  m=json.loads(p.read_text())
  if m.get('status')=='complete': snapshots.append({'directory':str(p.parent),'source':m.get('source'),'status':m.get('status'),'completed_utc':m.get('completed_utc'),'manifest_sha256':sha(p)})
 out['snapshots']=sorted(snapshots,key=lambda m:m['completed_utc'],reverse=True)[:5]
print(json.dumps(out))
'''.replace('ENV', repr(args.env)).replace('NAMES', repr(names())).replace('PROTECTED', repr(PROTECTED))
    r = subprocess.run(['ssh', '-o', 'BatchMode=yes', 'root@vps.clubunio.com',
                        'python3 -c ' + shlex.quote(code)], capture_output=True)
    require(r.returncode == 0, 'Native read-only snapshot failed; no remote diagnostic printed')
    data = json.loads(r.stdout)
    require(data['target'] == args.env and set(data['files']) == set(names()), 'Unexpected native snapshot')
    write_json(output, data)
    print(json.dumps({'target': args.env, 'files': len(data['files']), 'snapshot': str(output),
                      'sha256': digest(output.read_bytes())}))


def merge(native, base, feature):
    with tempfile.TemporaryDirectory() as folder:
        paths = [Path(folder) / n for n in ['native', 'base', 'feature']]
        for p, data in zip(paths, [native, base, feature]):
            p.write_bytes(data)
        r = subprocess.run(['git', 'merge-file', '--stdout', *map(str, paths)], capture_output=True)
        require(r.returncode in range(128), 'Three-way merge failed')
        return r.returncode, r.stdout


def ddl(files, env, php):
    with tempfile.TemporaryDirectory() as folder:
        paths = []
        for migration in MIGRATIONS:
            p = Path(folder) / (migration + '.php')
            p.write_bytes(files['database/clubunio/' + migration + '.php'])
            paths.append(str(p))
        program = 'require $argv[1]; $out=[]; foreach(array_slice($argv,2) as $p){$m=require $p;$out[]=$m->sql();} echo json_encode($out,JSON_THROW_ON_ERROR);'
        r = subprocess.run([php, '-r', program, str(REPO / 'vendor/autoload.php'), *paths], capture_output=True)
        require(r.returncode == 0, 'Cannot render sealed migration SQL')
        sql = '\n'.join(json.loads(r.stdout))
    role = "'clubunio_' || '" + env + "_app'"
    tables = ','.join('clubunio.' + t for t in TABLES)
    sequences = ','.join('clubunio.' + t + '_id_seq' for t in TABLES + ['admission_invoice_snapshots'])
    result = "BEGIN;\nSET LOCAL lock_timeout='10s';\nDO $$ BEGIN IF current_database()<>'clubunio_" + env + "' THEN RAISE EXCEPTION 'Unexpected admissions database'; END IF; END $$;\n"
    result += normalized(sql.encode()).decode() + '\n'
    # Split the role literal: the gate replaces every occurrence of clubunio_prod.
    result += 'DO $acl$ DECLARE app_role text := ' + role + '; BEGIN\n'
    for statement in [
        'REVOKE ALL ON TABLE ' + tables + ',clubunio.admission_invoice_snapshots FROM PUBLIC',
        'REVOKE ALL ON TABLE clubunio.admission_invoice_snapshots FROM %I',
        'GRANT SELECT,INSERT,UPDATE,DELETE ON TABLE ' + tables + ' TO %I',
        'GRANT SELECT,INSERT ON TABLE clubunio.admission_invoice_snapshots TO %I',
        'GRANT USAGE,SELECT ON SEQUENCE ' + sequences + ' TO %I',
    ]:
        result += "EXECUTE format('" + statement + "',app_role);\n"
    result += 'END $acl$;\n'
    for migration in MIGRATIONS:
        result += "INSERT INTO clubunio.migrations(migration,batch) SELECT '" + migration + "',coalesce(max(batch),0)+1 FROM clubunio.migrations;\n"
    return (result + 'COMMIT;\n').encode()


def build(args):
    baseline_path = Path(args.baseline).resolve()
    baseline = json.loads(baseline_path.read_text())
    env = baseline['target']
    require(env in ['stage', 'prod'] and baseline['root'] == '/home/runcloud/webapps/ClubUnio' + env.capitalize(), 'Target baseline required')
    allowlist = names()
    require(set(baseline['files']) == set(allowlist) and set(baseline['protected']) == set(PROTECTED), 'Refresh baseline for current allowlist')
    require(all(baseline['protected'].values()), 'Missing protected native configuration')
    out = Path(args.output).resolve()
    require(not out.exists() and out.parent.is_dir(), 'New private bundle directory required')
    require(re.fullmatch(r'/root/clubunio-releases/[a-zA-Z0-9_-]+', args.remote_dir), 'Dedicated root-private remote release directory required')
    base_ref = git('rev-parse', args.base_ref + '^{commit}').decode().strip()
    source_ref = git('rev-parse', args.source_ref + '^{commit}').decode().strip()
    out.mkdir(mode=0o700)
    resolutions_path = Path(args.resolutions).resolve() if args.resolutions else None
    resolutions = json.loads(resolutions_path.read_text()) if resolutions_path else {}
    files, before, inputs, conflicts = {}, {}, {}, []
    for name in allowlist:
        raw = base64.b64decode(baseline['files'][name], validate=True) if baseline['files'][name] is not None else None
        native = normalized(raw) if raw is not None else None
        base = content(base_ref, name)
        feature = normalized((REPO / name).read_bytes()) if args.working_tree else content(source_ref, name)
        require(feature is not None, 'Missing candidate source: ' + name)
        before[name] = digest(raw) if raw is not None else None
        binding = {'native_sha256': before[name], 'base_sha256': digest(base) if base is not None else None,
                   'feature_sha256': digest(feature)}
        if native == feature or native == base:
            rc, candidate = 0, feature
        elif base is None or native is None:
            rc, candidate = 1, feature
        else:
            rc, candidate = merge(native, base, feature)
        if rc and name in resolutions:
            resolution = resolutions[name]
            require(all(resolution.get(k) == v for k, v in binding.items()), 'Stale conflict resolution: ' + name)
            resolved = Path(resolution['path'])
            if not resolved.is_absolute():
                resolved = resolutions_path.parent / resolved
            candidate = resolved.read_bytes()
            require(digest(candidate) == resolution['resolved_sha256'], 'Resolved source hash changed: ' + name)
            require(b'<<<<<<<' not in candidate and b'>>>>>>>' not in candidate, 'Unresolved merge markers: ' + name)
            rc = 0
        if rc:
            filename = name.replace('/', '__') + '.conflict'
            (out / filename).write_bytes(candidate)
            conflicts.append({'file': name, **binding, 'conflict': filename})
        files[name] = candidate
        inputs[name] = binding
    if conflicts:
        write_json(out / 'conflicts.json', conflicts)
        raise RuntimeError('Merge conflicts retained privately; resolve with bound hashes and build into a new directory')
    live = ddl(files, env, args.php)
    (out / 'migration-live.sql').write_bytes(live)
    (out / 'migration-rehearsal.sql').write_bytes(live.replace(b'clubunio_prod', TOKEN.encode()) if env == 'prod' else live.replace(b'clubunio_stage', TOKEN.encode()))
    shutil.copyfile(REPO / OWNER, out / 'owner.py')
    (out / 'admission-legacy-migration.php').write_bytes(files[CLI])
    (out / 'AdmissionLegacyMigrationService.php').write_bytes(files[SERVICE])
    manifest = {'version': 1, 'target': env, 'root': baseline['root'], 'source_commit': source_ref,
                'base_commit': base_ref, 'working_tree': args.working_tree, 'baseline_sha256': digest(baseline_path.read_bytes()),
                'tenant_ids': [1, 3] if env == 'stage' else [12], 'before': before, 'protected': baseline['protected'],
                'inputs': inputs, 'files': {n: base64.b64encode(b).decode() for n, b in files.items()},
                'ddl_sha256': digest(live), 'owner_sha256': digest((out / 'owner.py').read_bytes()),
                'allowlist_sha256': digest(json.dumps(allowlist, separators=(',', ':')).encode()), 'cli': CLI}
    write_json(out / 'payload.json', manifest)
    pin = digest((out / 'payload.json').read_bytes())
    remote = args.remote_dir
    commands = {mode: ['/usr/bin/python3', remote + '/owner.py', env, mode, remote + '/payload.json', pin]
                for mode in ['prepare', 'rehearse', 'db-apply', 'source-apply', 'source-rollback']}
    write_json(out / 'commands.json', commands)
    write_json(out / 'bundle.json', {'remote_dir': remote, 'target': env, 'payload_sha256': pin,
                                   'files': {n: digest((out / n).read_bytes()) for n in ['owner.py', 'payload.json', 'migration-live.sql', 'migration-rehearsal.sql', 'admission-legacy-migration.php', 'AdmissionLegacyMigrationService.php']}})
    for p in out.iterdir():
        p.chmod(0o600)
    print(json.dumps({'target': env, 'files': len(files), 'bundle': str(out), 'payload_sha256': pin,
                      'working_tree': args.working_tree, 'business_migration_included_in_commands': False}))


def plan(args):
    folder = Path(args.bundle).resolve()
    bundle = json.loads((folder / 'bundle.json').read_text())
    require(bundle['target'] == 'prod', 'PROD bundle required')
    baseline = json.loads(Path(args.baseline).read_text())
    require(baseline['target'] == 'prod' and not baseline['runtime_mismatches'], 'Exact approved starting runtime required')
    runtime = baseline['expected_runtime']
    require(len(runtime) == 16 and all(re.fullmatch('[a-f0-9]{64}', h) for h in runtime.values()), 'Complete 16-entry runtime manifest required')
    require(baseline['gate_sha256'] == digest((REPO / 'tools/prod-release-svs-gate.py').read_bytes()), 'Installed gate differs from local reviewed tool')
    snapshot = next((s for s in baseline['snapshots'] if s['directory'] == args.snapshot_dir), None)
    require(snapshot is not None and snapshot['source'] == 'db_acdf8d_mysvs' and snapshot['status'] == 'complete', 'Captured complete source snapshot required')
    require(re.fullmatch(r'/root/clubunio-svs-production/runs/[a-f0-9]{32}/source', args.snapshot_dir), 'Runner-owned snapshot path required')
    age = (dt.datetime.now(dt.timezone.utc) - dt.datetime.fromisoformat(snapshot['completed_utc'])).total_seconds()
    require(0 <= age <= 10800, 'Snapshot expired; export separately and refresh read-only snapshot metadata')
    remote = bundle['remote_dir']
    manifest = json.loads((folder / 'payload.json').read_text())
    require(manifest['protected'] == baseline['protected'] and manifest['before'] == {
        n: digest(base64.b64decode(v, validate=True)) if v is not None else None for n, v in baseline['files'].items()
    }, 'Target baseline changed since bundle creation')
    changed = set(manifest['files']) & set(runtime)
    require(not changed, 'Admissions inventory overlaps importer runtime; separate explicit runtime review required')
    artifacts = {}
    for name, pin in bundle['files'].items():
        require(digest((folder / name).read_bytes()) == pin, 'Bundle artifact changed')
        artifacts[remote + '/' + name] = pin
    for item in args.artifact:
        local, dest = item.split('=', 1)
        require(dest.startswith(remote + '/') and '..' not in Path(dest).parts and dest not in artifacts, 'Extra artifact must have a unique release-private path')
        artifacts[dest] = digest(Path(local).read_bytes())
    commands = json.loads((folder / 'commands.json').read_text())
    owner = remote + '/owner.py'
    sealed_commands = [[ '/usr/bin/python3', owner, 'prod', mode, remote + '/payload.json', bundle['payload_sha256']]
                       for mode in ['db-apply', 'source-apply']]
    require(all(commands[m] == c for m, c in zip(['db-apply', 'source-apply'], sealed_commands)), 'Owner command inventory changed')
    if args.legacy_rehearsal:
        legacy_path = Path(args.legacy_rehearsal).resolve()
        legacy = json.loads(legacy_path.read_text())
        require(legacy['version'] == 1 and legacy['target'] == 'prod' and legacy.get('rollback') is True
                and legacy.get('outbound') == 0 and [t['tenant_id'] for t in legacy['tenants']] == [12]
                and all(t['replay_writes'] == 0 and t['historical_business_data_unchanged'] is True for t in legacy['tenants']), 'Original successful PROD copy rehearsal JSON required')
        dest = remote + '/legacy-rehearsal.json'
        require(dest not in artifacts, 'Duplicate legacy rehearsal artifact destination')
        artifacts[dest] = digest(legacy_path.read_bytes())
        sealed_commands.append(['/usr/bin/python3', owner, 'prod', 'legacy-apply', remote + '/payload.json',
                                bundle['payload_sha256'], dest, artifacts[dest]])
    if args.extra_commands:
        for command in json.loads(Path(args.extra_commands).read_text()):
            require(isinstance(command, list) and len(command) >= 2 and command[0] in ['/usr/bin/python3', PHP, '/bin/bash']
                    and all(isinstance(x, str) and '\0' not in x for x in command)
                    and command[1] in artifacts, 'Parent command must be an exact argument array with a sealed private entry point')
            sealed_commands.append(command)
    result = {'version': 1, 'release_id': args.release_id or uuid.uuid4().hex,
              'source_commit': manifest['source_commit'], 'gate_sha256': baseline['gate_sha256'],
              'target': 'clubunio_prod', 'direction': 'phpmaker_prod_to_clubunio_prod', 'snapshot_dir': args.snapshot_dir,
              'migration_sql': remote + '/migration-rehearsal.sql', 'migration_live_sql': remote + '/migration-live.sql',
              'artifacts': artifacts, 'expected_runtime': runtime, 'commands': sealed_commands}
    require(re.fullmatch('[a-f0-9]{32}', result['release_id']), '32 hex release ID required')
    if args.schema_sha256:
        require(re.fullmatch('[a-f0-9]{64}', args.schema_sha256), 'Reviewed schema SHA256 required')
        result['expected_schema_sha256'] = args.schema_sha256
    write_json(Path(args.output).resolve(), result)
    print(json.dumps({'plan': str(Path(args.output).resolve()), 'release_id': result['release_id'],
                      'runtime_entries': len(runtime), 'commands': len(sealed_commands), 'gate_executed': False}))


def main():
    os.umask(0o077)
    parser = argparse.ArgumentParser(description=__doc__)
    sub = parser.add_subparsers(dest='mode', required=True)
    p = sub.add_parser('snapshot', help='SSH reads only; write a new local private baseline')
    p.add_argument('--env', choices=['stage', 'prod'], required=True)
    p.add_argument('--output', required=True)
    p = sub.add_parser('build', help='Local-only target-specific three-way package')
    for name in ['baseline', 'output', 'base-ref', 'remote-dir']:
        p.add_argument('--' + name, required=True)
    p.add_argument('--source-ref', default='HEAD')
    p.add_argument('--working-tree', action='store_true', help='Explicitly seal reviewed uncommitted candidate bytes; source_commit remains the reference commit')
    p.add_argument('--resolutions', help='JSON map: path, native/base/feature_sha256, resolved_sha256 per conflicted file')
    p.add_argument('--php', default='php')
    p = sub.add_parser('plan', help='Local-only private PROD plan; never inspect/check/apply')
    for name in ['bundle', 'baseline', 'snapshot-dir', 'output']:
        p.add_argument('--' + name, required=True)
    p.add_argument('--release-id')
    p.add_argument('--schema-sha256')
    p.add_argument('--extra-commands', help='Parent-owned separate activation/backfill command arrays')
    p.add_argument('--legacy-rehearsal', help='Original parent CLI copy rehearsal JSON; seals a separate authorized legacy-apply command')
    p.add_argument('--artifact', action='append', default=[], metavar='LOCAL=REMOTE')
    args = parser.parse_args()
    {'snapshot': snapshot, 'build': build, 'plan': plan}[args.mode](args)


if __name__ == '__main__':
    try:
        main()
    except Exception as error:
        print(json.dumps({'status': 'stopped', 'reason': str(error) if isinstance(error, RuntimeError) else type(error).__name__}))
        raise SystemExit(1)

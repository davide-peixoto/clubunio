"""Activate only reviewed DEV representative flags after the completed billing migration.

Default is a read-only preflight plus private evidence. Apply requires the exact
preflight SHA. Existing source, auth, other configuration, roles and queues stay
unchanged. No cache:clear/config:cache, provider call or automatic DB rollback.
"""

import argparse
import hashlib
import json
import os
from pathlib import Path
import re
import socket
import tempfile
import types

HOME = Path('/root/clubunio-releases/representative-billing-activation-20261130')
HELPER_SHA = '92870704c2f1fccce5663bb955c56713cc8eeeefc923cd21debd84d9fd46f060'
ENV_KEYS = {'CLUBUNIO_REPRESENTATIVES_ENABLED': b'true', 'CLUBUNIO_REPRESENTATIVES_TENANT_IDS': b'4'}


def require(ok, message):
    if not ok:
        raise RuntimeError(message)


def sha(data):
    return hashlib.sha256(data).hexdigest()


def env_candidate(original):
    updated = original
    stripped_before = original
    for key, value in ENV_KEYS.items():
        pattern = re.compile(rb'(?m)^[ \t]*(?:export[ \t]+)?' + key.encode() + rb'[ \t]*=[^\r\n]*(?:\r?\n|$)')
        require(len(pattern.findall(original)) == 1, 'Exactly one existing reviewed flag required: ' + key)
        stripped_before = pattern.sub(b'', stripped_before)
        updated = pattern.sub(lambda _: key.encode() + b'=' + value + b'\n', updated)
    stripped_after = updated
    for key in ENV_KEYS:
        stripped_after = re.sub(rb'(?m)^[ \t]*(?:export[ \t]+)?' + key.encode() + rb'[ \t]*=[^\r\n]*(?:\r?\n|$)', b'', stripped_after)
    require(stripped_before == stripped_after, 'Unrelated environment bytes changed')
    return updated


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--helpers', type=Path, required=True)
    parser.add_argument('--manifest', type=Path, required=True)
    parser.add_argument('--manifest-sha256', required=True)
    parser.add_argument('--apply', action='store_true')
    parser.add_argument('--preflight', type=Path)
    parser.add_argument('--preflight-sha256')
    args = parser.parse_args()
    require(os.geteuid() == 0 and socket.getfqdn() == 'svs-pi-server', 'Root on exact DEV Pi required')
    os.umask(0o077)
    require(sha(args.helpers.read_bytes()) == HELPER_SHA, 'Exact sealed deployment helper required')
    h = types.ModuleType('sealed_billing_activation_helpers')
    h.__file__ = str(args.helpers)
    exec(compile(args.helpers.read_bytes(), str(args.helpers), 'exec'), h.__dict__)
    h.private_file(args.helpers)
    h.private_file(args.manifest)
    require(sha(args.manifest.read_bytes()) == args.manifest_sha256, 'Reviewed manifest changed')
    manifest = h.read_json(args.manifest.read_bytes())
    require(manifest['task'] == 'representative-billing-20261130' and manifest['environment'] == 'dev'
            and manifest['host'] == 'svs-pi-server' and manifest['database'] == 'clubunio_dev'
            and manifest['release'] == str(h.RELEASE) and manifest['adapters_reviewed'] is True,
            'Exact reviewed DEV source manifest required')
    paths = [h.runtime_path(row['path']) for row in manifest['files']]
    require(len(paths) == len(set(paths)) == 36, 'Exact 36 reviewed runtime files required')
    expected = {row['path']: row['after_sha256'] for row in manifest['files']}
    h.identity()
    require(all(h.sha(h.RELEASE / path) == pin for path, pin in expected.items()), 'Reviewed source not fully installed')
    home = HOME
    h.no_links(home)
    home.mkdir(parents=True, exist_ok=True, mode=0o700)
    require(home.stat().st_uid == 0 and not home.stat().st_mode & 0o077, 'Private evidence directory required')
    guard = h.CONFIG_GUARD + r'''
if(($c['clubunio-representatives']['enabled']??null)!==false
 ||($c['clubunio-representatives']['tenant_ids']??null)!==[])throw new RuntimeException('Expected inactive representatives');
$dsn='pgsql:host='.$d['host'].';port='.$d['port'].';dbname=clubunio_dev;sslmode=verify-full;connect_timeout=5';
foreach(['sslrootcert','sslcert','sslkey'] as $k)if(!empty($d[$k]))$dsn.=';'.$k.'='.$d[$k];
$p=new PDO($dsn,$d['username'],$d['password'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$p->beginTransaction();$p->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ READ ONLY');$p->exec("SET LOCAL statement_timeout='10s'");
$m=$p->query("SELECT migration FROM clubunio.migrations WHERE migration LIKE '2026_11_30_0200%' ORDER BY migration")->fetchAll(PDO::FETCH_COLUMN);
if(count($m)!==7||end($m)!=='2026_11_30_020070_representative_billing')throw new RuntimeException('Seven migrations required');
$members=(int)$p->query('SELECT count(*) FROM clubunio.members WHERE tenant_id=4')->fetchColumn();
$ledger=(int)$p->query('SELECT count(*) FROM clubunio.representative_billing_migrations WHERE tenant_id=4')->fetchColumn();
$bad=(int)$p->query("SELECT count(*) FROM clubunio.members m LEFT JOIN clubunio.representative_billing_migrations l ON l.tenant_id=m.tenant_id AND l.member_id=m.id WHERE m.tenant_id=4 AND (l.id IS NULL OR (l.state='migrated' AND (m.billing_recipient_mode='legacy' OR m.billing_representative_id IS DISTINCT FROM l.selected_representative_id)) OR (l.state='review' AND m.billing_recipient_mode<>'legacy'))")->fetchColumn();
if($members<1||$members!==$ledger||$bad!==0)throw new RuntimeException('Complete reviewed migration required');
$counts=$p->query("SELECT state,count(*) AS count FROM clubunio.representative_billing_migrations WHERE tenant_id=4 GROUP BY state ORDER BY state")->fetchAll(PDO::FETCH_ASSOC);
$p->commit();echo json_encode(['members'=>$members,'ledger'=>$ledger,'invalid'=>$bad,'counts'=>$counts]);
'''
    db_state = json.loads(h.run([h.PHP, '-r', guard, str(h.RELEASE / h.CONFIG)]))
    snapshot = {path: h.sha(h.RELEASE / path) for path in [*paths, *h.PROTECTED, h.CONFIG, h.ROUTES]}
    environment = (h.RELEASE / '.env').read_bytes()
    candidate_env = env_candidate(environment)
    binding = {'manifest_sha256': args.manifest_sha256, 'snapshot': snapshot, 'database': db_state,
               'metadata': {path: h.metadata(h.RELEASE / path) for path in ['.env', h.CONFIG]},
               'environment_candidate_sha256': sha(candidate_env)}
    key = h.encryption_key()
    if not args.apply:
        require(args.preflight is None and args.preflight_sha256 is None, 'Unexpected apply arguments')
        work = Path(tempfile.mkdtemp(prefix='preflight-', dir=home))
        h.write_json(work / 'preflight.json', binding)
        print(json.dumps({'preflight_only': True, 'path': str(work / 'preflight.json'),
                          'sha256': sha((work / 'preflight.json').read_bytes()), 'database': db_state}))
        return
    require(args.preflight is not None and args.preflight_sha256 is not None, 'Pinned preflight required')
    h.private_file(args.preflight)
    require(args.preflight.is_relative_to(home) and sha(args.preflight.read_bytes()) == args.preflight_sha256
            and h.read_json(args.preflight.read_bytes()) == binding, 'Stale activation preflight')
    work = args.preflight.parent
    require(not (work / 'backup.json').exists() and not (work / 'complete.json').exists(), 'No activation reuse')
    cipher = ['openssl', 'enc', '-aes-256-cbc', '-pbkdf2', '-iter', '200000', '-pass', 'file:' + str(key)]
    originals = {'.env': environment, h.CONFIG: (h.RELEASE / h.CONFIG).read_bytes()}
    backups = {}
    for path, data in originals.items():
        encrypted = h.run([*cipher, '-salt'], data=data)
        require(h.run([*cipher, '-d'], data=encrypted) == data, 'Encrypted rollback verification failed')
        backup = work / (('environment' if path == '.env' else 'config') + '-before.enc')
        backup.write_bytes(encrypted)
        backups[path] = str(backup)
    h.write_json(work / 'backup.json', {'encrypted': backups, 'metadata': binding['metadata']})
    env_path = work / 'environment-candidate'
    env_path.write_bytes(candidate_env)
    config_path = work / 'config-candidate.php'
    h.run([h.PHP, '-r', h.CONFIG_GUARD + r'''
$before=$c;$c['clubunio-representatives']['enabled']=true;$c['clubunio-representatives']['tenant_ids']=[4];
$check=$c;$check['clubunio-representatives']=$before['clubunio-representatives'];
if($check!==$before)throw new RuntimeException('Unrelated config changed');
if(file_put_contents($argv[2],'<?php return '.var_export($c,true).';'.PHP_EOL,LOCK_EX)===false)throw new RuntimeException('Config write');
''', str(h.RELEASE / h.CONFIG), str(config_path)])
    h.run([h.PHP, '-l', str(config_path)])
    down = h.maintenance_path()
    maintenance_hash = None
    installed = []
    def artisan(*command):
        return h.run(['runuser', '-u', 'www-data', '--', h.PHP, str(h.RELEASE / 'artisan'), *command], cwd=h.RELEASE)
    try:
        require({path: h.sha(h.RELEASE / path) for path in snapshot} == snapshot, 'Concurrent change before activation')
        require(not down.exists(), 'Foreign maintenance')
        artisan('down', '--retry=60')
        maintenance_hash = h.sha(down)
        require(maintenance_hash is not None, 'Maintenance ownership missing')
        require(json.loads(h.run([h.PHP, '-r', guard, str(h.RELEASE / h.CONFIG)])) == db_state,
                'Migration state changed immediately before activation')
        for path, candidate in [('.env', env_path), (h.CONFIG, config_path)]:
            require(h.sha(h.RELEASE / path) == snapshot[path], 'Concurrent configuration change')
            h.install(candidate, h.RELEASE / path, binding['metadata'][path])
            installed.append(path)
        verify = h.CONFIG_GUARD + r'''
if(($c['clubunio-representatives']['enabled']??null)!==true
 ||($c['clubunio-representatives']['tenant_ids']??null)!==[4])throw new RuntimeException('Activation mismatch');
'''
        h.run([h.PHP, '-r', verify, str(h.RELEASE / h.CONFIG)])
        require(all(h.sha(h.RELEASE / path) == pin for path, pin in snapshot.items() if path not in originals),
                'Unrelated source/cache changed')
        h.run(['systemctl', 'reload', 'php8.3-fpm'])
        require(h.sha(down) == maintenance_hash, 'Maintenance changed')
        artisan('up')
        h.write_json(work / 'complete.json', {'activated': True, 'tenant_ids': [4], 'database': db_state,
                     'manifest_sha256': args.manifest_sha256, 'other_environment_bytes_preserved': True,
                     'mfa_changed': False, 'roles_changed': False, 'workers_started': False})
        print(json.dumps({'activated': True, 'tenant_ids': [4], 'evidence': str(work / 'complete.json')}))
    except BaseException:
        if maintenance_hash is not None and h.CURRENT.resolve(strict=True) == h.RELEASE and h.sha(down) == maintenance_hash:
            for path in reversed(installed):
                expected_hash = sha(candidate_env) if path == '.env' else h.sha(config_path)
                require(h.sha(h.RELEASE / path) == expected_hash, 'Concurrent change prevents automatic rollback')
                restore = work / 'restore-private'
                restore.write_bytes(originals[path])
                h.install(restore, h.RELEASE / path, binding['metadata'][path])
                restore.unlink()
            h.run(['systemctl', 'reload', 'php8.3-fpm'])
            artisan('up')
            h.write_json(work / 'rollback.json', {'restored': True, 'database_restored': False})
        raise
    finally:
        env_path.unlink(missing_ok=True)
        config_path.unlink(missing_ok=True)


if __name__ == '__main__':
    main()

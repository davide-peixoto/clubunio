"""Atomic Stage sandbox promotion. Never run before sealed acceptance and restore gates."""
import hashlib
import importlib.util
import io
import json
import os
from pathlib import Path
import pwd
import socket
import subprocess
import sys
import tarfile

HOME = Path('/root/clubunio-releases/payment-sandbox-stage-20261207')
CURRENT = Path('/home/runcloud/webapps/ClubUnioStage')
PHP = '/RunCloud/Packages/php83rc/bin/php'
USER = 'clubunio-stage'
KEY = Path('/root/clubunio-backups/master.key')


def sha(data): return hashlib.sha256(data).hexdigest()


def run(args, data=None):
    result = subprocess.run(args, cwd=CURRENT, input=data, capture_output=True)
    if result.returncode:
        with (HOME / 'private-runtime-errors.log').open('ab') as stream: stream.write(result.stderr + b'\n')
        raise RuntimeError('Stage runtime command failed: ' + Path(args[0]).name)
    return result.stdout


def artisan(command): return run(['runuser', '-u', USER, '--', PHP, str(CURRENT / 'artisan'), command])


def filedata(path):
    assert not path.is_symlink() and path.resolve().is_relative_to(CURRENT)
    return path.read_bytes() if path.is_file() else None


def metadata(path):
    data = filedata(path)
    if data is None: return None
    state = path.stat()
    acl = run(['getfacl', '--absolute-names', '--omit-header', str(path)]).decode()
    return {'sha256': sha(data), 'uid': state.st_uid, 'gid': state.st_gid, 'mode': state.st_mode & 0o777, 'acl': acl}


def replace(path, data, info):
    assert path.resolve().is_relative_to(CURRENT) and not path.is_symlink()
    parent = path.parent; missing = []
    while not parent.exists(): missing.append(parent); parent = parent.parent
    for directory in reversed(missing):
        directory.mkdir(mode=0o755); os.chown(directory, info['uid'], info['gid']); os.chmod(directory, 0o755)
    temporary = path.with_name(path.name + '.sandbox-stage-next')
    assert not temporary.exists()
    try:
        temporary.write_bytes(data);os.chown(temporary, info['uid'], info['gid']);os.chmod(temporary, info['mode'])
        if info.get('acl'): run(['setfacl', '--set-file=-', str(temporary)], info['acl'].encode())
        os.replace(temporary, path)
    finally: temporary.unlink(missing_ok=True)


def main():
    assert len(sys.argv) == 2 and sys.argv[1] == 'apply'
    assert os.geteuid() == 0 and socket.getfqdn() == 'vps.clubunio.com'
    assert str(CURRENT.resolve()) == '/home/runcloud/webapps/ClubUnioStage'
    assert HOME.is_dir() and not HOME.is_symlink() and not (HOME / 'before.json').exists()
    assert not (CURRENT / 'storage/framework/down').exists()
    os.umask(0o077)
    spec = importlib.util.spec_from_file_location('sandbox_stage_database', HOME / 'database.py')
    database = importlib.util.module_from_spec(spec);spec.loader.exec_module(database)
    manifest, proof = database.promotion_gates()
    baseline = json.loads((HOME / 'stage-snapshot.json').read_text())
    assert baseline['root'] == str(CURRENT) and baseline['target'] == 'stage'
    files = {}
    with tarfile.open(HOME / 'payment-sandbox-stage.tar.gz') as archive:
        assert {m.name for m in archive.getmembers()} == set(manifest['files'])
        for member in archive.getmembers():
            assert member.isfile() and not member.name.startswith('/') and '..' not in Path(member.name).parts
            assert member.name.startswith(('app/ClubUnio/', 'app/Console/Commands/', 'bootstrap/', 'config/', 'routes/', 'lang/', 'resources/', 'public/js/', 'public/css/', 'database/clubunio/', 'tools/'))
            data = archive.extractfile(member).read()
            assert sha(data) == manifest['files'][member.name]['sha256']
            files[member.name] = data
    default_owner = pwd.getpwnam(USER)
    entries = {};backup = io.BytesIO()
    cache_names = ['bootstrap/cache/config.php', 'bootstrap/cache/routes-v7.php']
    with tarfile.open(fileobj=backup, mode='w') as archive:
        for name in [*files, *cache_names]:
            path = CURRENT / name;info = metadata(path)
            if name in files:
                assert (info['sha256'] if info else None) == manifest['files'][name]['before_sha256'], 'Stage changed after public snapshot: ' + name
                prior = baseline['files'][name]
                if prior: assert {k: info[k] for k in ['uid', 'gid', 'mode', 'acl']} == {k: prior[k] for k in ['uid', 'gid', 'mode', 'acl']}, 'Stage ACL changed: ' + name
            entries[name] = info
            if info:
                data = path.read_bytes();entry = tarfile.TarInfo(name);entry.size = len(data);entry.mode = 0o600
                archive.addfile(entry, io.BytesIO(data))
    assert entries['bootstrap/cache/config.php'] is not None
    cipher = HOME / 'runtime-before.tar.enc'
    assert KEY.is_file() and not KEY.is_symlink() and not cipher.exists()
    run(['openssl', 'enc', '-aes-256-cbc', '-salt', '-pbkdf2', '-iter', '200000', '-pass', 'file:' + str(KEY), '-out', str(cipher)], backup.getvalue())
    (HOME / 'before.json').write_text(json.dumps(entries, indent=2))
    config_patch = HOME / 'enable-stage-cache.php'
    config_patch.write_text("<?php $p='/home/runcloud/webapps/ClubUnioStage/bootstrap/cache/config.php';$c=require $p;if(($c['app']['url']??null)!=='https://stage.clubunio.com'||($c['database']['connections']['clubunio']['database']??null)!=='clubunio_stage')throw new RuntimeException('WRONG_STAGE_CONFIG');$c['clubunio-integration-platform']=['enabled'=>true,'development'=>true];$c['clubunio-payment-sandbox']=['enabled'=>true,'deployment'=>'stage','providers'=>['stripe','sumup','saferpay']];file_put_contents($p,'<?php return '.var_export($c,true).';');echo 'STAGE_CACHE_PATCHED';")
    installed = False; worker_changed = False
    try:
        artisan('down')
        # Additive DB stays installed on a code rollback; never restore a whole Stage DB automatically.
        if not (HOME / 'ddl-applied.json').exists(): run(['python3', str(HOME / 'database.py'), 'apply'])
        applied = json.loads((HOME / 'ddl-applied.json').read_text())
        assert applied['ok'] and applied['database'] == 'clubunio_stage' and applied['ddl_sha256'] == proof['ddl_sha256']
        for name, data in files.items():
            info = entries[name] or {'uid': default_owner.pw_uid, 'gid': default_owner.pw_gid,
                'mode': 0o644 if name.startswith(('public/css/', 'public/js/')) else 0o640}
            replace(CURRENT / name, data, info)
            if name.endswith('.php'): run([PHP, '-l', str(CURRENT / name)])
        run([PHP, str(config_patch)])
        assert metadata(CURRENT / 'bootstrap/cache/config.php')['acl'] == entries['bootstrap/cache/config.php']['acl']
        artisan('route:cache');artisan('view:cache')
        for cache in cache_names:
            info = entries[cache]
            if info and (CURRENT / cache).is_file():
                os.chown(CURRENT / cache, info['uid'], info['gid']);os.chmod(CURRENT / cache, info['mode'])
                run(['setfacl', '--set-file=-', str(CURRENT / cache)], info['acl'].encode())
        raw = run(['runuser', '-u', USER, '--', PHP, str(CURRENT / 'tools/payment-sandbox-native-qa.php'), str(CURRENT), 'stage'])
        qa = json.loads(raw)
        assert qa['ok'] and qa['rollback'] and qa['failed'] == [] and qa['count'] >= 40
        for name, data in files.items():
            assert filedata(CURRENT / name) == data
            if entries[name]:
                current = metadata(CURRENT / name)
                assert all(current[k] == entries[name][k] for k in ['uid', 'gid', 'mode', 'acl'])
        worker = json.loads(run(['python3', str(HOME / 'worker.py'), 'stage', 'apply']))
        assert worker['ok'];worker_changed = worker['changed']
        artisan('up')
        result = {'ok': True, 'target': 'stage', 'qa': qa, 'manifest': {n: v['sha256'] for n, v in manifest['files'].items()},
                  'worker': worker, 'existing_acl_preserved': True, 'config_cache_only': True, 'database_additive': True,
                  'provider_credentials_copied': False, 'native_runtime_http_smoke_pending': True}
        (HOME / 'installed.json').write_text(json.dumps(result, indent=2));installed = True
        print(json.dumps({'ok': True, 'target': 'stage', 'checks': qa['count'], 'files': len(files), 'http_smoke_pending': True}))
    finally:
        if not installed:
            if worker_changed: run(['python3', str(HOME / 'worker.py'), 'stage', 'rollback'])
            decoded = run(['openssl', 'enc', '-d', '-aes-256-cbc', '-pbkdf2', '-iter', '200000', '-pass', 'file:' + str(KEY), '-in', str(cipher)])
            with tarfile.open(fileobj=io.BytesIO(decoded)) as archive:
                originals = {m.name: archive.extractfile(m).read() for m in archive.getmembers()}
            for name, info in entries.items():
                if info is None: (CURRENT / name).unlink(missing_ok=True)
                else: replace(CURRENT / name, originals[name], info)
            artisan('view:clear');artisan('up')
            restored = all(metadata(CURRENT / n) == info for n, info in entries.items())
            (HOME / 'rolled-back.json').write_text(json.dumps({'ok': restored, 'target': 'stage', 'runtime_restored': restored, 'additive_database_retained': True}))
            assert restored, 'Stage runtime rollback verification failed'


if __name__ == '__main__': main()

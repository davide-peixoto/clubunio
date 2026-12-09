"""Dedicated sandbox worker units. render/probe are non-mutating; apply/rollback are explicit."""
import argparse
import hashlib
import json
import os
from pathlib import Path
import re
import socket
import subprocess
import tempfile

TARGETS = {
    'dev': {'host': 'svs-pi-server', 'root': '/var/www/svs-laravel/current', 'user': 'www-data',
            'php': '/usr/bin/php', 'url': 'https://dev.clubunio.ch', 'database': 'clubunio_dev',
            'storage': '/var/www/svs-laravel/shared/storage'},
    'stage': {'host': 'vps.clubunio.com', 'root': '/home/runcloud/webapps/ClubUnioStage', 'user': 'clubunio-stage',
              'php': '/RunCloud/Packages/php83rc/bin/php', 'url': 'https://stage.clubunio.com', 'database': 'clubunio_stage',
              'storage': '/home/runcloud/webapps/ClubUnioStage/storage'},
}
UNIT_DIR = Path('/etc/systemd/system')


def run(args, check=True):
    result = subprocess.run(args, capture_output=True)
    if check and result.returncode: raise RuntimeError('sandbox_worker_command_failed_' + Path(args[0]).name)
    return result


def marker(target): return '# ClubUnio sandbox payment worker v1; target=' + target + '; managed-by=deploy/payment-sandbox-worker.py'


def gate_code(target):
    c = TARGETS[target]
    # Only a safe outcome is printed. Configuration values and credentials never leave PHP.
    return ("if(gethostname()!==" + repr(c['host']) + ")exit(2);$root=realpath(" + repr(c['root']) + ");"
            "require $root.'/vendor/autoload.php';$app=require $root.'/bootstrap/app.php';"
            "$app->make(Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap();"
            "if(app()->environment('local','testing')||!app(App\\ClubUnio\\Integrations\\Payments\\Sandbox\\SandboxGate::class)->enabled()"
            "||config('clubunio-payment-sandbox.deployment')!==" + repr(target) + "||rtrim((string)config('app.url'),'/')!==" + repr(c['url']) +
            "||config('database.connections.clubunio.database')!==" + repr(c['database']) +
            "||config('database.connections.clubunio.username')!==" + repr(c['database'] + '_app') + ")exit(3);echo 'SANDBOX_WORKER_GATE_OK';")


def quote_unit(value):
    assert '\n' not in value and '\r' not in value
    return '"' + value.replace('\\', '\\\\').replace('"', '\\"').replace('%', '%%').replace('$', '$$') + '"'


def render(target, runtime_root, storage_root, cache_root):
    assert target in TARGETS
    c = TARGETS[target]
    for path in [runtime_root, storage_root, cache_root]: assert re.fullmatch(r'/[A-Za-z0-9_./-]+', str(path))
    assert str(storage_root) == c['storage']
    if target == 'dev': assert re.fullmatch(r'/var/www/svs-laravel/releases/[A-Za-z0-9_-]+', str(runtime_root))
    else: assert str(runtime_root) == c['root']
    assert str(cache_root) == str(runtime_root) + '/bootstrap/cache'
    name = 'clubunio-payment-sandbox-' + target
    gate = c['php'] + ' -r ' + quote_unit(gate_code(target))
    service = marker(target) + '\n' + """[Unit]
Description=ClubUnio sandbox payment reconciliation (TARGET)
Wants=network-online.target
After=network-online.target

[Service]
Type=oneshot
User=USER
Group=USER
WorkingDirectory=ROOT
ExecStartPre=GATE
ExecStart=PHP ROOT/artisan clubunio:payment-sandbox:process --limit=1
TimeoutStartSec=240
UMask=0077
NoNewPrivileges=true
PrivateTmp=true
ProtectSystem=strict
ProtectHome=read-only
ReadWritePaths=STORAGE CACHE
StandardOutput=journal
StandardError=journal
""".replace('TARGET', target).replace('USER', c['user']).replace('ROOT', str(runtime_root)).replace('GATE', gate).replace('PHP', c['php']).replace('STORAGE', str(storage_root)).replace('CACHE', str(cache_root))
    timer = marker(target) + '\n' + """[Unit]
Description=ClubUnio sandbox payment reconciliation timer (TARGET)

[Timer]
OnBootSec=30s
OnUnitActiveSec=10s
AccuracySec=1s
Unit=NAME.service

[Install]
WantedBy=timers.target
""".replace('TARGET', target).replace('NAME', name)
    return {name + '.service': service.encode(), name + '.timer': timer.encode()}


def context(target):
    c = TARGETS[target]
    assert os.geteuid() == 0 and socket.gethostname() == c['host']
    root = Path(c['root']).resolve(strict=True)
    storage = (root / 'storage').resolve(strict=True);cache = (root / 'bootstrap/cache').resolve(strict=True)
    assert Path(c['php']).is_file() and not UNIT_DIR.is_symlink()
    return c, render(target, root, storage, cache)


def before_units(target, units):
    result = {}
    for name in units:
        path = UNIT_DIR / name
        assert not path.is_symlink()
        if path.exists():
            body = path.read_text();assert body.splitlines()[0] == marker(target), 'Unmanaged existing sandbox unit'
            state = path.stat();result[name] = {'body': body, 'uid': state.st_uid, 'gid': state.st_gid, 'mode': state.st_mode & 0o777}
        else:
            # Refuse a vendor unit or a non-file override with the same name.
            loaded = run(['systemctl', 'show', name, '--property=FragmentPath', '--value'], check=False).stdout.decode().strip()
            assert loaded == '', 'Existing sandbox unit outside managed location'
            result[name] = None
        override = UNIT_DIR / (name + '.d')
        assert not override.exists() and not override.is_symlink(), 'Sandbox unit has unreviewed drop-in configuration'
    return result


def gate(target):
    c = TARGETS[target]
    result = run(['runuser', '-u', c['user'], '--', c['php'], '-r', gate_code(target)])
    assert result.stdout == b'SANDBOX_WORKER_GATE_OK', 'Sandbox deployment gate failed'


def verify_units(units):
    with tempfile.TemporaryDirectory(prefix='clubunio-payment-worker-') as folder:
        paths = []
        for name, data in units.items():
            path = Path(folder) / name;path.write_bytes(data);paths.append(str(path))
        run(['systemd-analyze', 'verify', *paths])


def write(path, data, info=None):
    temporary = path.with_name(path.name + '.sandbox-worker-next')
    assert not temporary.exists() and not temporary.is_symlink() and not path.is_symlink()
    try:
        temporary.write_bytes(data)
        os.chown(temporary, info['uid'] if info else 0, info['gid'] if info else 0)
        os.chmod(temporary, info['mode'] if info else 0o644)
        os.replace(temporary, path)
    finally: temporary.unlink(missing_ok=True)


def rollback(target, home):
    prior = json.loads((home / 'before.json').read_text())
    timer = 'clubunio-payment-sandbox-' + target + '.timer'
    service = 'clubunio-payment-sandbox-' + target + '.service'
    run(['systemctl', 'disable', '--now', timer], check=False)
    run(['systemctl', 'stop', service], check=False)
    for name, info in prior['units'].items():
        path = UNIT_DIR / name
        assert not path.is_symlink()
        if path.exists(): assert path.read_text().splitlines()[0] == marker(target)
        if info is None: path.unlink(missing_ok=True)
        else: write(path, info['body'].encode(), info)
    run(['systemctl', 'daemon-reload'])
    if prior['timer_enabled']: run(['systemctl', 'enable', timer])
    if prior['timer_active']: run(['systemctl', 'start', timer])
    (home / 'rolled-back.json').write_text(json.dumps({'ok': True, 'target': target, 'only_owned_units_changed': True}))


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('target', choices=['dev', 'stage']);parser.add_argument('operation', choices=['render', 'probe', 'apply', 'rollback'])
    args = parser.parse_args();target = args.target
    c, units = context(target)
    home = Path('/root/clubunio-releases/payment-sandbox-worker-' + target + '-20261207')
    if args.operation == 'render':
        print(json.dumps({n: data.decode() for n, data in units.items()}));return
    if args.operation == 'rollback': rollback(target, home);print(json.dumps({'ok': True, 'rolled_back': True, 'target': target}));return
    previous = before_units(target, units);gate(target);verify_units(units)
    if args.operation == 'probe': print(json.dumps({'ok': True, 'target': target, 'gate': True, 'systemd_syntax': True, 'mutated': False}));return
    if target == 'stage':
        # Stage promotion may start this timer only after the same sealed deployment gates.
        import importlib.util
        path = Path('/root/clubunio-releases/payment-sandbox-stage-20261207/database.py')
        spec = importlib.util.spec_from_file_location('stage_worker_gates', path);database = importlib.util.module_from_spec(spec);spec.loader.exec_module(database)
        database.promotion_gates()
        applied = json.loads((path.parent / 'ddl-applied.json').read_text());assert applied['ok'] and applied['database'] == 'clubunio_stage'
    timer = 'clubunio-payment-sandbox-' + target + '.timer'
    identical = all(previous[n] is not None and previous[n]['body'].encode() == data for n, data in units.items())
    if identical and run(['systemctl', 'is-enabled', timer], check=False).returncode == 0 and run(['systemctl', 'is-active', timer], check=False).returncode == 0:
        print(json.dumps({'ok': True, 'target': target, 'changed': False}));return
    assert not home.is_symlink()
    os.umask(0o077);home.mkdir(parents=True, exist_ok=True, mode=0o700)
    assert not (home / 'before.json').exists(), 'Review previous worker receipt before replacing units'
    before = {'units': previous, 'timer_enabled': run(['systemctl', 'is-enabled', timer], check=False).returncode == 0,
              'timer_active': run(['systemctl', 'is-active', timer], check=False).returncode == 0}
    (home / 'before.json').write_text(json.dumps(before, indent=2))
    try:
        for name, data in units.items(): write(UNIT_DIR / name, data, previous[name])
        run(['systemctl', 'daemon-reload']);gate(target)
        run(['systemctl', 'enable', '--now', timer]);run(['systemctl', 'is-active', timer])
        result = {'ok': True, 'target': target, 'changed': True, 'units': {n: hashlib.sha256(data).hexdigest() for n, data in units.items()},
                  'interval_seconds': 10, 'account_limit': 1, 'timeout_seconds': 240}
        (home / 'installed.json').write_text(json.dumps(result, indent=2));print(json.dumps(result))
    except Exception:
        rollback(target, home);raise


if __name__ == '__main__': main()

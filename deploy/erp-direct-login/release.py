"""Prepare the private ERP vhost plan. Only the ticketed owner may install it."""
import hashlib
import ipaddress
import json
import os
from pathlib import Path
import socket
import subprocess
import sys
import time
import uuid

from verify import HOME, NGINX, SITE, rehearse, smoke, recovery, request, check_redirect

ROOT = Path('/root/clubunio-svs-production')
GATE = ROOT / 'release-gate/prod-release-svs-gate.py'
VHOST = Path('/etc/nginx-rc/conf.d/zz-clubunio-erp-prod.conf')
ORIGINAL = 'a501945cd64c3bd534d23175d6a87db5846220ca65b046a5d07555562dd853d0'
BEFORE = HOME / 'vhost.before'
AFTER = HOME / 'vhost.after'
PLAN = HOME / 'plan.json'
OWNER = r'''
require 'vendor/autoload.php';
$app=require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$a=App\ClubUnio\Http\OwnerDesk::authorization();
$b=App\ClubUnio\Http\OwnerDesk::authorization();
if (!str_starts_with($a, 'https://auth.clubunio.com/') || $a===$b) exit(1);
echo 'ok';
'''


def sha(path):
    return hashlib.sha256(path.read_bytes()).hexdigest()


def prepare(commit):
    assert not PLAN.exists() and sha(VHOST) == ORIGINAL
    assert sha(GATE) == 'c9fd3e876f3600a20f167adbca0da48d6a1c4429b25f1cc451f711b4b556109e'
    rehearse()
    route = subprocess.check_output(['ip', '-j', '-4', 'route', 'get', socket.gethostbyname(SITE)])
    source = str(ipaddress.IPv4Address(json.loads(route)[0]['prefsrc']))
    fragment = (HOME / 'entry.conf').read_text().replace('@OWNER_SOURCE@', source)
    BEFORE.write_bytes(VHOST.read_bytes())
    marker = ' location / {\n  proxy_pass http://127.0.0.1:18080;'
    assert BEFORE.read_text().count(marker) == 1
    AFTER.write_text(BEFORE.read_text().replace(marker, fragment + '\n' + marker))
    artifacts = [HOME / name for name in ('release.py', 'verify.py', 'entry.conf')] + [BEFORE, AFTER]
    baseline = json.loads((ROOT / 'native-release-state.json').read_text())
    plan = dict(version=2, release_id=uuid.uuid4().hex, source_commit=commit,
                gate_sha256=sha(GATE), target='clubunio_prod', migration_sql=None,
                migration_live_sql=None, expected_data_changes=[], expected_runtime=baseline['runtime'],
                artifacts={str(f): sha(f) for f in artifacts},
                commands=[['/usr/bin/python3', str(HOME / 'release.py'), 'install']])
    PLAN.write_text(json.dumps(plan, indent=2) + '\n')
    print(plan['release_id'], baseline['schema_sha256'], sha(AFTER))


def replace(candidate):
    tmp = VHOST.with_suffix('.tmp-' + uuid.uuid4().hex)
    with tmp.open('xb') as f:
        f.write(candidate.read_bytes())
        f.flush()
        os.fsync(f.fileno())
    tmp.replace(VHOST)
    subprocess.run([NGINX, '-t'], check=True)
    subprocess.run(['systemctl', 'reload', 'nginx-rc'], check=True)
    # A successful HUP only acknowledges the signal. Wait for a new worker
    # to serve the actual vhost on a fresh local TLS connection.
    deadline = time.monotonic() + 45
    while time.monotonic() < deadline:
        time.sleep(1)
        response = request('/', loopback=True)
        if candidate == AFTER and response[0] == 302:
            check_redirect(response)
            break
        if candidate == BEFORE and response[0] == 200 and b'login_email' in response[2]:
            break
    else:
        raise RuntimeError('ERP vhost reload did not converge')
    assert sha(VHOST) == sha(candidate)


def install():
    subprocess.run(['/usr/bin/python3', str(GATE), 'authorize', '--ticket',
                    os.environ['CLUBUNIO_SVS_RELEASE_TICKET'], '--command-json',
                    json.dumps(['/usr/bin/python3', *sys.argv])], check=True)
    assert sha(VHOST) == sha(BEFORE) == ORIGINAL and not VHOST.is_symlink()
    try:
        replace(AFTER)
        smoke()
        result = subprocess.run(['runuser', '-u', 'clubunio-prod', '--',
                                 '/RunCloud/Packages/php83rc/bin/php', '-r', OWNER],
                                cwd='/home/runcloud/webapps/ClubUnioProd', capture_output=True, timeout=35)
        if result.returncode or result.stdout.strip() != b'ok':
            raise RuntimeError('Platform owner launch failed')
        recovery()
        (HOME / 'installed.json').write_text(json.dumps(dict(vhost=sha(VHOST), https=True,
                                                             owner=True, recovery=True, session=True)))
    except BaseException:
        if sha(VHOST) == sha(AFTER):
            replace(BEFORE)
        raise


if __name__ == '__main__':
    if not __debug__ or os.geteuid() != 0 or socket.getfqdn() != 'vps.clubunio.com':
        raise RuntimeError('Expected production VPS and assertions')
    os.umask(0o077)
    if sys.argv[1:] == ['install']:
        install()
    elif len(sys.argv) == 3 and sys.argv[1] == 'prepare':
        prepare(sys.argv[2])
    else:
        raise SystemExit('Expected prepare COMMIT or ticketed install')

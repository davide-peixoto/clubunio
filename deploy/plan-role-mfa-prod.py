"""Prepare a code/config-only gate plan; never deploy or derive new pins from an unapproved runtime."""
import base64
import hashlib
import json
import os
from pathlib import Path
import re
import socket
import sys
import uuid

HOME = Path('/root/clubunio-releases/role-mfa-stage-prod-20261203')
IMPORT = Path('/root/clubunio-svs-production')
APP = Path('/home/runcloud/webapps/ClubUnioProd')


def sha(path):
    return hashlib.sha256(path.read_bytes()).hexdigest()


def main():
    if os.geteuid() != 0 or socket.getfqdn() != 'vps.clubunio.com' or len(sys.argv) != 2 or not re.fullmatch('[a-f0-9]{40}', sys.argv[1]):
        raise RuntimeError('Root VPS and committed source required')
    os.umask(0o077)
    payload = HOME / 'payload-prod.json'
    m = json.loads(payload.read_text())
    if m['source_commit'] != sys.argv[1]:
        raise RuntimeError('Source commit mismatch')
    stage = json.loads((HOME / 'complete-stage.json').read_text())
    if not stage['enabled'] or stage['qa']['checks'] < 29 or stage['health'] != 200:
        raise RuntimeError('Stage not accepted')
    expected = json.loads((IMPORT / 'runtime-files.json').read_text())
    if any(sha(APP / n) != h for n, h in expected.items()):
        raise RuntimeError('Importer runtime already diverges; separate review required')
    for name, digest in m['before'].items():
        if (sha(APP / name) if (APP / name).is_file() else None) != digest:
            raise RuntimeError('Concurrent source change')
    prospective = dict(expected)
    for name, body in m['files'].items():
        if name in prospective:
            prospective[name] = hashlib.sha256(base64.b64decode(body, validate=True)).hexdigest()
    prior = json.loads((Path('/root/clubunio-releases/mfa-stepup-20261203/plan.json')).read_text())
    owner = HOME / 'activate-role-mfa-release.py'
    artifacts = [owner, payload, Path(__file__).resolve(), HOME / 'prepare.py', HOME / 'qa.php',
                 HOME / 'complete-stage.json', HOME / 'check-role-mfa-release-provider.py',
                 HOME / 'provider-clubunio-verein-prod.json', HOME / 'provider-clubunio-platform-prod.json']
    gate = IMPORT / 'release-gate/prod-release-svs-gate.py'
    plan = dict(version=1, release_id=uuid.uuid4().hex, source_commit=sys.argv[1], gate_sha256=sha(gate),
                target='clubunio_prod', direction='phpmaker_prod_to_clubunio_prod',
                snapshot_dir=prior['snapshot_dir'], migration_sql=None, migration_live_sql=None,
                artifacts={str(p): sha(p) for p in artifacts}, expected_runtime=prospective,
                commands=[['/usr/bin/python3', str(owner), 'prod', str(payload), sha(payload)]])
    path = HOME / 'plan.json'
    with path.open('x') as handle:
        json.dump(plan, handle, indent=2)
    print(json.dumps({'release_id': plan['release_id'], 'plan_sha256': sha(path), 'expected_runtime_files': len(prospective), 'database_migration': False}))


if __name__ == '__main__':
    main()

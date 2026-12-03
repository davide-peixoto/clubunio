"""Prepare exact native auth deltas without changing runtime or provider configuration."""
import base64
import hashlib
import json
import os
from pathlib import Path
import socket
import subprocess
import sys

ROOT = Path('/root/clubunio-releases/role-mfa-stage-prod-20261203')
CONTROLLER = 'app/ClubUnio/Http/PlatformOidcController.php'
QA = 'tools/role-mfa-release-qa.php'
OLD = b"if ($club && ($webMfa || $config['invites_enabled']) && $actor?->active"
NEW = b"if ($club && ($webMfa || $roleMfa) && $actor?->active"


def sha(value):
    return hashlib.sha256(value).hexdigest()


def main():
    if os.geteuid() != 0 or socket.getfqdn() != 'vps.clubunio.com' or len(sys.argv) not in [3, 4]:
        raise RuntimeError('VPS root, target and committed source required')
    env, commit = sys.argv[1:3]
    candidate_only = len(sys.argv) == 4 and sys.argv[3] == '--candidate-only'
    if len(sys.argv) == 4 and not candidate_only:
        raise RuntimeError('Unknown mode')
    if env not in ['stage', 'prod'] or len(commit) != 40:
        raise RuntimeError('Wrong target/source')
    os.umask(0o077)
    ROOT.mkdir(mode=0o700, exist_ok=True)
    root = Path('/home/runcloud/webapps/ClubUnio' + env.capitalize())
    source = (root / CONTROLLER).read_bytes()
    if source.count(OLD) != 1 or NEW in source:
        raise RuntimeError('Review changed native portal condition')
    candidate = source.replace(OLD, NEW)
    (ROOT / (env + '-controller.php')).write_bytes(candidate)
    if candidate_only:
        print(json.dumps({'target': env, 'candidate_sha256': sha(candidate), 'runtime_changed': False}))
        return
    qa = (ROOT / 'qa.php').read_bytes()
    manifest = dict(target=env, source_commit=commit, before={CONTROLLER: sha(source), QA: sha((root / QA).read_bytes()) if (root / QA).exists() else None},
                    files={CONTROLLER: base64.b64encode(candidate).decode(), QA: base64.b64encode(qa).decode()},
                    protected={n: sha((root / n).read_bytes()) if (root / n).is_file() else None
                               for n in ['.env', '.env.postgresql.local', 'bootstrap/cache/config.php', 'composer.lock']})
    path = ROOT / ('payload-' + env + '.json')
    with path.open('x') as f:
        json.dump(manifest, f, indent=2)
    print(json.dumps({'target': env, 'payload_sha256': sha(path.read_bytes()), 'controller_sha256': sha(candidate), 'runtime_changed': False}))


if __name__ == '__main__':
    main()

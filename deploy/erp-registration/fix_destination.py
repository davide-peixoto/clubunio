"""Correct the local loop variable without changing archive contents."""
import hashlib, json, os, socket, subprocess, sys
from pathlib import Path

if os.getuid() or socket.getfqdn() != 'vps.clubunio.com':
    raise RuntimeError('host')
os.umask(0o077)
gate = '/root/clubunio-svs-production/release-gate/prod-release-svs-gate.py'
subprocess.run(['/usr/bin/python3', gate, 'authorize', '--ticket', os.environ['CLUBUNIO_SVS_RELEASE_TICKET'],
                '--command-json', json.dumps(['/usr/bin/python3'] + sys.argv)], check=True)
target = Path('/usr/local/sbin/clubunio-postgresql-backup.py')
old = target.read_bytes()
if hashlib.sha256(old).hexdigest() != 'c732fd1c36df041e6596349921af89a55ae2b68f9bf914c2280c64f9ced7a259':
    raise RuntimeError('version')
new = old.replace(b'for folder in (', b'for registration_root in (').replace(b"directory = Path('/') / folder", b"directory = Path('/') / registration_root")
compile(new, str(target), 'exec')
tmp = target.with_suffix('.registration-fix')
with tmp.open('xb') as out:
    out.write(new)
tmp.chmod(0o700)
tmp.replace(target)

import hashlib
import json
import os
from pathlib import Path
import subprocess
import sys

home = Path(__file__).resolve().parent
target = Path('/root/clubunio-svs-production/release-gate/prod-release-svs-gate.py')
source = home / target.name
subprocess.run(['/usr/bin/python3', str(source), 'authorize', '--ticket',
                os.environ['CLUBUNIO_SVS_RELEASE_TICKET'], '--command-json',
                json.dumps(['/usr/bin/python3'] + sys.argv)], check=True)
old = target.read_bytes()
new = source.read_bytes()
if hashlib.sha256(old).hexdigest() != 'a07fbd85f99d607223a134e51335f61fa62c1dd30f2dd8eb9dce89d987df640b':
    raise RuntimeError('unexpected original')
if hashlib.sha256(new).hexdigest() != 'c9fd3e876f3600a20f167adbca0da48d6a1c4429b25f1cc451f711b4b556109e':
    raise RuntimeError('unexpected candidate')
os.umask(0o077)
with (home / 'original.py').open('xb') as f:
    f.write(old)
tmp = target.with_suffix('.erp-new')
with tmp.open('xb') as f:
    f.write(new)
tmp.chmod(0o700)
tmp.replace(target)

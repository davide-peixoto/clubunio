"""Ticket-bound gate upgrade / importer readiness. Never writes ClubUnio data."""
import hashlib
import json
import os
from pathlib import Path
import shutil
import subprocess
import sys

H = Path('/root/clubunio-releases/delta-preservation-20261204')
GATE = Path('/root/clubunio-svs-production/release-gate/prod-release-svs-gate.py')


def sha(path):
    return hashlib.sha256(path.read_bytes()).hexdigest()


def main():
    assert os.geteuid() == 0 and sys.argv[1:] in [['gate'], ['importer-ready']]
    os.umask(0o077)
    subprocess.run(['/usr/bin/python3', str(GATE), 'authorize', '--ticket', os.environ['CLUBUNIO_SVS_RELEASE_TICKET'], '--command-json', json.dumps(['/usr/bin/python3', *sys.argv])], check=True, capture_output=True)
    manifest = json.loads((H / 'manifest.json').read_text())
    candidate = H / 'prod-release-svs-gate.py'
    assert sha(candidate) == manifest['gate_after']
    if sys.argv[1] == 'gate':
        assert sha(GATE) == manifest['gate_before'] and not GATE.is_symlink()
        shutil.copy2(GATE, H / 'gate-before.py')
        temporary = GATE.with_name('gate-next.py')
        assert not temporary.exists()
        shutil.copy2(GATE, temporary)
        temporary.write_bytes(candidate.read_bytes())
        assert sha(temporary) == manifest['gate_after']
        temporary.replace(GATE)
    else:
        assert sha(GATE) == manifest['gate_after']
    subprocess.run(['curl', '--fail', '--silent', '--output', '/dev/null', 'https://app.clubunio.com/up'], check=True, capture_output=True)
    print(json.dumps({'status': 'passed', 'phase': sys.argv[1], 'live_data_writes': False}))


if __name__ == '__main__':
    main()

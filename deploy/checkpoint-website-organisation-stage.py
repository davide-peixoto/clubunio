#!/usr/bin/python3
"""Record a manually installed, byte-verified Stage release; never changes code."""
import fcntl
import importlib.util
import json
import os
import shutil
import sys

if os.geteuid() != 0 or len(sys.argv) != 3 or sys.argv[1] != '--verify-installed':
    raise SystemExit('Explicit root verification required')
spec = importlib.util.spec_from_file_location('worker', '/usr/local/sbin/clubunio-stage-deploy.py')
worker = importlib.util.module_from_spec(spec)
spec.loader.exec_module(worker)
with (worker.STATE / 'deploy.lock').open('w') as lock:
    fcntl.flock(lock, fcntl.LOCK_EX)
    state = json.loads((worker.STATE / 'state.json').read_text())
    if state['revision'] != '645bfaf1bd4534321bb7dcb953787f735027e6be':
        raise RuntimeError('Unexpected baseline; preserve state')
    worker.git('fetch', '--quiet', 'origin', 'refs/heads/stage:refs/remotes/origin/stage')
    revision = worker.git('rev-parse', 'refs/remotes/origin/stage').decode().strip()
    if revision != sys.argv[2]:
        raise RuntimeError('Stage advanced; review again')
    worker.git('merge-base', '--is-ancestor', state['revision'], revision)
    checked = []
    for line in worker.git('diff', '--name-status', '--no-renames', state['revision'], revision).decode().splitlines():
        status, name = line.split('\t', 1)
        if not worker.classify(name):
            continue
        if status not in ('A', 'M') or worker.normalized(worker.target(name).read_bytes()) != worker.normalized(worker.blob(revision, name)):
            raise RuntimeError('Installed source mismatch: ' + name)
        checked.append(name)
    if len(checked) != 7:
        raise RuntimeError('Unexpected release surface')
    backup = worker.STATE / 'organisation-baseline-before.json'
    if backup.exists():
        raise RuntimeError('Checkpoint already saved')
    shutil.copy2(worker.STATE / 'state.json', backup)
    worker.write_state({'revision': revision, 'previous': state['revision'], 'files': len(checked),
        'mode': 'verified-manual-native-patch', 'backup': '/root/clubunio-releases/organisation-stage-20261130-224041'})
    print('Verified installed Stage files and recorded checkpoint:', len(checked))

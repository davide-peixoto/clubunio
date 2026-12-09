"""Prepare the closed training-cancellation DEV delta; SSH reads only, no deployment."""
import argparse
import base64
import hashlib
import io
import json
from pathlib import Path
import shlex
import subprocess
import tarfile

ROOT = Path(__file__).resolve().parents[1]
OUT = ROOT / 'storage/framework/testing/team-training-cancellations-dev-20261201'
FEATURE = '0c3cc71c'
RELEASE = '/var/www/svs-laravel/releases/20261128-clubunio-bexio-members-v1'
FILES = [
    'app/ClubUnio/Services/TeamTrainingOccurrenceService.php',
    'lang/de/team_training_occurrences.php',
    'lang/en/team_training_occurrences.php',
    'app/ClubUnio/Services/PitchPlanningService.php',
    'app/ClubUnio/Services/TeamPlanningService.php',
]
QA = 'tools/team-training-cancellations-dev-qa.php'


def git(*args):
    return subprocess.check_output(['git', '-C', str(ROOT), *args])


def normal(data):
    return data.replace(b'\r\n', b'\n').replace(b'clubora.', b'clubunio.')


def main():
    global OUT
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--attempt', type=int, default=1)
    parser.add_argument('--emit-qa', action='store_true')
    args = parser.parse_args()
    if args.emit_qa:
        target = ROOT / 'storage/framework/testing/team-training-cancellations-dev-qa.php'
        target.parent.mkdir(parents=True, exist_ok=True)
        target.write_bytes(normal((ROOT / QA).read_bytes()))
        print(str(target))
        return
    assert 1 <= args.attempt <= 10
    if args.attempt != 1:
        OUT = OUT.with_name(OUT.name + '-' + str(args.attempt))
    assert not OUT.exists(), 'Existing package must be retained/reviewed, never overwritten.'
    remote = '''import base64,hashlib,json,pathlib,sys
root=pathlib.Path('/var/www/svs-laravel/current').resolve()
assert str(root)=='/var/www/svs-laravel/releases/20261128-clubunio-bexio-members-v1'
result={'release':str(root),'files':{},'protected':{}}
for name in json.load(sys.stdin):
 p=root/name; assert p.resolve().is_relative_to(root) and not p.is_symlink()
 assert not p.exists() or p.is_file()
 result['files'][name]={'sha256':hashlib.sha256(p.read_bytes()).hexdigest() if p.is_file() else None,'data':base64.b64encode(p.read_bytes()).decode() if p.is_file() else None}
for name in ['.env','bootstrap/cache/config.php','composer.lock']:
 result['protected'][name]=hashlib.sha256((root/name).read_bytes()).hexdigest()
print(json.dumps(result))'''
    live = json.loads(subprocess.check_output(['ssh', '-o', 'BatchMode=yes', 'admin@svs-pi-server',
        'sudo -n python3 -c ' + shlex.quote(remote)], input=json.dumps(FILES + [QA]).encode()))
    OUT.mkdir(parents=True)
    baseline = {'release': live['release'], 'feature_commit': git('rev-parse', FEATURE).decode().strip(),
                'files': {}, 'protected': live['protected']}
    manifest = {}
    for name in FILES + [QA]:
        source = (ROOT / name).read_bytes() if name == QA else git('show', FEATURE + ':' + name)
        candidate = normal(source)
        previous = live['files'][name]
        baseline['files'][name] = previous['sha256']
        if previous['data'] is not None:
            native = base64.b64decode(previous['data'])
            saved = OUT / 'before' / name
            saved.parent.mkdir(parents=True, exist_ok=True)
            saved.write_bytes(native)
            base = subprocess.run(['git', '-C', str(ROOT), 'show', FEATURE + '^:' + name], capture_output=True)
            assert base.returncode == 0, 'Unexpected pre-existing new target: ' + name
            if normal(native) != normal(base.stdout):
                parts = [OUT / 'merge-candidate', OUT / 'merge-base', OUT / 'merge-native']
                for path, data in zip(parts, [candidate, normal(base.stdout), normal(native)]):
                    path.write_bytes(data)
                merged = subprocess.run(['git', 'merge-file', '-p', *map(str, parts)], capture_output=True)
                assert merged.returncode == 0, 'Native merge needs explicit review: ' + name
                candidate = merged.stdout
        path = OUT / 'candidate' / name
        path.parent.mkdir(parents=True, exist_ok=True)
        path.write_bytes(candidate)
        manifest[name] = hashlib.sha256(candidate).hexdigest()
    (OUT / 'baseline.json').write_text(json.dumps(baseline, indent=2))
    (OUT / 'manifest.json').write_text(json.dumps(manifest, indent=2))
    with tarfile.open(OUT / 'payload.tar.gz', 'w:gz') as archive:
        for name in manifest:
            data = (OUT / 'candidate' / name).read_bytes()
            info = tarfile.TarInfo(name)
            info.size, info.mode = len(data), 0o640
            archive.addfile(info, io.BytesIO(data))
    print(json.dumps({'files': len(manifest), 'feature_commit': baseline['feature_commit'], 'output': str(OUT)}))


if __name__ == '__main__':
    main()

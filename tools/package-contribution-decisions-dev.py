"""Prepare only the committed contribution delta, merging preserved native variants."""
import base64
import hashlib
import io
import json
from pathlib import Path
import shlex
import subprocess
import tarfile

ROOT = Path(__file__).resolve().parents[1]
OUT = ROOT / 'storage/framework/testing/dev-closure-20261201/contributions'
COMMIT = 'e732133b59843cdde4a01e48afbac43b1cfb7986'

def git(*args):
    return subprocess.check_output(['git', '-C', str(ROOT), *args])

def normal(data):
    return data.replace(b'\r\n', b'\n').replace(b'clubora.', b'clubunio.').replace(b'search_path=pg_catalog,clubora', b'search_path=pg_catalog,clubunio')

def main():
    assert not (OUT / 'baseline.json').exists(), 'Review existing package before retry'
    OUT.mkdir(parents=True, exist_ok=True)
    names = [n for n in git('diff-tree', '--no-commit-id', '--name-only', '-r', COMMIT).decode().splitlines()
             if n.startswith(('app/', 'config/', 'lang/', 'resources/', 'database/clubunio/'))]
    remote = '''import base64,hashlib,json,pathlib,sys
root=pathlib.Path('/var/www/svs-laravel/current').resolve()
assert str(root)=='/var/www/svs-laravel/releases/20261128-clubunio-bexio-members-v1'
result={'release':str(root),'files':{},'protected':{}}
for name in json.load(sys.stdin):
 p=root/name; assert not p.is_symlink()
 result['files'][name]={'sha256':hashlib.sha256(p.read_bytes()).hexdigest() if p.is_file() else None,'data':base64.b64encode(p.read_bytes()).decode() if p.is_file() else None}
for name in ['.env','bootstrap/cache/config.php','composer.lock']:
 result['protected'][name]=hashlib.sha256((root/name).read_bytes()).hexdigest()
print(json.dumps(result))'''
    live = json.loads(subprocess.check_output(['ssh', '-o', 'BatchMode=yes', 'admin@svs-pi-server',
        'sudo -n python3 -c ' + shlex.quote(remote)], input=json.dumps(names).encode()))
    baseline = {'release': live['release'], 'source_commit': COMMIT, 'files': {}, 'protected': live['protected']}
    manifest = {}
    conflicts = []
    for name in names:
        target = OUT / 'candidate' / name
        target.parent.mkdir(parents=True, exist_ok=True)
        target.write_bytes(normal(git('show', COMMIT + ':' + name)))
        old = live['files'][name]
        baseline['files'][name] = old['sha256']
        if old['data']:
            native = base64.b64decode(old['data'])
            saved = OUT / 'before' / name
            saved.parent.mkdir(parents=True, exist_ok=True)
            saved.write_bytes(native)
            base = subprocess.run(['git', '-C', str(ROOT), 'show', COMMIT + '^:' + name], capture_output=True)
            assert base.returncode == 0, 'Unexpected existing native addition: ' + name
            if normal(native) != normal(base.stdout):
                (OUT / 'merge-base').write_bytes(normal(base.stdout))
                (OUT / 'merge-native').write_bytes(normal(native))
                merged = subprocess.run(['git', 'merge-file', '-p', str(target), str(OUT / 'merge-base'), str(OUT / 'merge-native')], capture_output=True)
                target.write_bytes(merged.stdout)
                if merged.returncode: conflicts.append(name)
        manifest[name] = hashlib.sha256(target.read_bytes()).hexdigest()
    (OUT / 'baseline.json').write_text(json.dumps(baseline, indent=2))
    assert not conflicts, 'Native conflicts require review: ' + ', '.join(conflicts)
    (OUT / 'manifest.json').write_text(json.dumps(manifest, indent=2))
    with tarfile.open(OUT / 'payload.tar.gz', 'w:gz') as archive:
        for name in manifest:
            data = (OUT / 'candidate' / name).read_bytes()
            info = tarfile.TarInfo(name); info.size = len(data); info.mode = 0o644
            archive.addfile(info, io.BytesIO(data))
    print(json.dumps({'files': len(manifest), 'conflicts': 0, 'protected': list(live['protected'])}))

if __name__ == '__main__': main()

"""Read-only DEV source review for the committed representative billing release."""

import argparse
import hashlib
import importlib.util
import json
from pathlib import Path
import subprocess
import tarfile

ROOT = Path(__file__).resolve().parents[1]
RELEASE = '/var/www/svs-laravel/releases/20261128-clubunio-bexio-members-v1'
BASE = '2c251535'
HEAD = 'd7319d19'
ADAPTERS = ['app/ClubUnio/Mobile/' + name + '.php' for name in (
    'MobileAccess', 'MobileInvoiceController', 'MobileMemberData', 'MobilePublicIntake')]
EXCLUDED = {'app/ClubUnio/Http/PlatformOidcController.php', *[
    'app/ClubUnio/Services/' + name + '.php' for name in (
        'AccountSecurity', 'KeycloakMobileAssurance', 'KeycloakWebAssurance', 'RoleMfaPolicy')],
    'config/clubunio-role-mfa.php'}


def run(args):
    return subprocess.run(args, cwd=ROOT, check=True, capture_output=True).stdout


def sha(data):
    return hashlib.sha256(data).hexdigest() if data is not None else None


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--output', type=Path, required=True)
    parser.add_argument('--adapters', type=Path, help='Reviewed adapter directory with after/ and review/chosen-manifest.json')
    parser.add_argument('--archive', action='store_true', help='Seal the reviewed files as a file-only uncompressed tar')
    args = parser.parse_args()
    output = args.output.resolve()
    if not output.is_relative_to(ROOT / 'storage/app') or output.exists():
        raise RuntimeError('A new ignored storage/app directory is required')
    spec = importlib.util.spec_from_file_location('old_prepare', ROOT / 'deploy/prepare-club-requirements.py')
    helpers = importlib.util.module_from_spec(spec)
    spec.loader.exec_module(helpers)
    adapters = {}
    if args.adapters:
        adapter_root = args.adapters.resolve()
        if not adapter_root.is_relative_to(ROOT / 'storage/app'):
            raise RuntimeError('Reviewed ignored adapter directory required')
        reviewed = json.loads((adapter_root / 'review/chosen-manifest.json').read_text(encoding='utf-8'))
        if reviewed['head'] != run(['git', 'rev-parse', HEAD]).decode().strip():
            raise RuntimeError('Adapter review is not bound to this commit')
        adapters = {entry['path']: entry for entry in reviewed['files']}
        if set(adapters) != set(ADAPTERS):
            raise RuntimeError('Exact four reviewed adapters required')
    paths = []
    for path in run(['git', 'diff', '--name-only', BASE, HEAD]).decode().splitlines():
        if path.startswith(('app/', 'config/', 'routes/', 'lang/', 'public/js/', 'resources/views/')):
            helpers.runtime_path(path)
            if path in EXCLUDED:
                raise RuntimeError('Excluded authentication source in billing delta')
            paths.append(path)
    paths = sorted(set(paths + ADAPTERS))
    remote = "import base64,json,pathlib,sys; r=pathlib.Path(" + repr(RELEASE) + "); "
    remote += "p=json.load(sys.stdin); print(json.dumps({n:base64.b64encode((r/n).read_bytes()).decode() if (r/n).is_file() else None for n in p}))"
    # Input contains only the explicit allowlisted code paths, never config caches or secrets.
    result = subprocess.run(['ssh', '-o', 'BatchMode=yes', 'admin@svs-pi-server',
                             'sudo -n python3 -c ' + __import__('shlex').quote(remote)],
                            input=json.dumps(paths).encode(), capture_output=True, check=True)
    import base64
    sources = json.loads(result.stdout)
    output.mkdir(parents=True)
    entries = []
    for path in paths:
        before = base64.b64decode(sources[path]) if sources[path] is not None else None
        local = helpers.normalize(run(['git', 'show', HEAD + ':' + path]))
        if path in adapters:
            chosen = adapters[path]
            merged = (adapter_root / 'after' / path).read_bytes()
            if sha(before) != chosen['before_sha256'] or sha(merged) != chosen['after_sha256'] or merged != helpers.normalize(merged):
                raise RuntimeError('Reviewed adapter or its active baseline changed: ' + path)
            local = merged
        try:
            base = helpers.normalize(run(['git', 'show', BASE + ':' + path]))
        except subprocess.CalledProcessError:
            base = None
        normalized_before = helpers.normalize(before) if before is not None else None
        for side, data in [('before', before), ('after', local)]:
            if data is not None:
                target = output / side / path
                target.parent.mkdir(parents=True, exist_ok=True)
                target.write_bytes(data)
        entries.append({'path': path, 'before_sha256': sha(before), 'after_sha256': sha(local),
                        'base_sha256': sha(base), 'baseline_matches_base': normalized_before == base,
                        'deferred_adapter': path in ADAPTERS})
    manifest = {'version': 1, 'task': 'representative-billing-20261130', 'environment': 'dev',
                'host': 'svs-pi-server', 'release': RELEASE, 'database': 'clubunio_dev',
                'base': BASE, 'head': HEAD, 'adapters_reviewed': bool(adapters), 'files': entries}
    (output / 'source-review.json').write_text(json.dumps(manifest, indent=2) + '\n', encoding='utf-8')
    if args.archive:
        if not adapters:
            raise RuntimeError('Never package unreviewed adapter variants')
        with tarfile.open(output / 'payload.tar', 'x:') as archive:
            archive.add(output / 'source-review.json', arcname='source-review.json', recursive=False)
            for entry in entries:
                for side in ['before', 'after']:
                    target = output / side / entry['path']
                    if target.is_file():
                        archive.add(target, arcname=side + '/' + entry['path'], recursive=False)
    print(json.dumps({'output': str(output), 'files': len(entries), 'divergent': [
        entry['path'] for entry in entries if not entry['baseline_matches_base']]}))


if __name__ == '__main__':
    main()

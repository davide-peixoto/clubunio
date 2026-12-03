"""Install only the reviewed help catalogue/media delta; PROD requires the gate."""
import hashlib
import json
import os
from pathlib import Path
import shutil
import subprocess
import sys
import uuid

HOME = Path('/root/clubunio-releases/help-library-20261203')
GATE = '/root/clubunio-svs-production/release-gate/prod-release-svs-gate.py'
PHP = '/RunCloud/Packages/php83rc/bin/php'


def sha(path):
    return hashlib.sha256(path.read_bytes()).hexdigest()


def run(args, data=None):
    result = subprocess.run(args, input=data, capture_output=True)
    if result.returncode:
        with (HOME / 'errors-private.log').open('ab') as log:
            log.write(result.stdout + result.stderr)
        raise RuntimeError('Help release check failed; private diagnostic retained')
    return result.stdout


def main():
    assert os.geteuid() == 0
    os.umask(0o077)
    target = sys.argv[1]
    assert target in ['stage', 'prod']
    root = Path('/home/runcloud/webapps/ClubUnio' + target.title())
    if target == 'prod':
        run(['/usr/bin/python3', GATE, 'authorize', '--ticket', os.environ['CLUBUNIO_SVS_RELEASE_TICKET'],
             '--command-json', json.dumps(['/usr/bin/python3', *sys.argv])])
        assert json.loads((HOME / 'stage-applied.json').read_text())['passed']
    manifest = json.loads((HOME / 'manifest.json').read_text())
    protected = {str(p): sha(p) for p in [root / '.env', root / 'bootstrap/cache/config.php', root / 'bootstrap/cache/routes-v7.php']}
    backup = HOME / ('before-' + target + '-' + uuid.uuid4().hex)
    backup.mkdir(mode=0o700)
    for name, expected in manifest['baseline'][target].items():
        dest = root / name
        assert (sha(dest) if dest.exists() else None) == expected, 'Concurrent help change'
        assert sha(HOME / 'files' / name) == manifest['files'][name]
        if name.endswith('.php'):
            run([PHP, '-l', str(HOME / 'files' / name)])
    changed = []
    try:
        for name in manifest['files']:
            dest = root / name
            assert dest.parent.is_dir() and not dest.is_symlink()
            previous = backup / name
            previous.parent.mkdir(parents=True, exist_ok=True)
            if dest.exists():
                shutil.copy2(dest, previous)
            temporary = dest.with_name(dest.name + '.help-next')
            assert not temporary.exists()
            # copy2 preserves existing mode and ACL; new media use the same-surface
            # chat illustration as a known runtime/web-readable ACL template.
            template = dest if dest.exists() else dest.parent / 'chat.png'
            assert template.is_file()
            shutil.copy2(template, temporary)
            temporary.write_bytes((HOME / 'files' / name).read_bytes())
            st = template.stat()
            os.chown(temporary, st.st_uid, st.st_gid)
            temporary.replace(dest)
            changed.append(name)
        assert all(sha(Path(p)) == value for p, value in protected.items())
        assert all(sha(root / name) == value for name, value in manifest['files'].items())
        run(['systemctl', 'reload', 'php83rc-fpm'])
        qa = json.loads(run(['runuser', '-u', 'clubunio-' + target, '--', PHP,
                             '-r', 'eval("?>".stream_get_contents(STDIN));', str(root)], (HOME / 'verify-help.php').read_bytes()))
        assert qa['passed'] and qa['counts'] == {'app': 34, 'web': 60}
        report = {'passed': True, 'target': target, 'files': len(changed), 'qa': qa, 'backup': str(backup),
                  'config_and_routes_unchanged': True, 'database_writes': 0,
                  'hashes': {name: sha(root / name) for name in changed}}
        (HOME / (target + '-applied.json')).write_text(json.dumps(report, indent=2) + '\n')
        print(json.dumps({k: report[k] for k in ['passed', 'target', 'files', 'qa', 'config_and_routes_unchanged', 'database_writes']}))
    except BaseException:
        for name in reversed(changed):
            dest = root / name
            assert sha(dest) == manifest['files'][name], 'Concurrent change blocks rollback'
            previous = backup / name
            if previous.exists():
                st = dest.stat()
                shutil.copy2(previous, dest)
                os.chown(dest, st.st_uid, st.st_gid)
            else:
                dest.unlink()
        run(['systemctl', 'reload', 'php83rc-fpm'])
        raise


if __name__ == '__main__':
    main()

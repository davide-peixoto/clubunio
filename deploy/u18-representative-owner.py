"""Install the pinned U18 access policy under a fresh PROD gate ticket."""
import base64
import hashlib
import json
import os
from pathlib import Path
import shutil
import subprocess
import sys
import tempfile

ROOT = Path('/home/runcloud/webapps/ClubUnioProd')
PHP = '/RunCloud/Packages/php83rc/bin/php'
GATE = '/root/clubunio-svs-production/release-gate/prod-release-svs-gate.py'
FILES = {
    'app/ClubUnio/Services/ParentAccessPolicy.php',
    'app/ClubUnio/Services/AutomaticClubIdentity.php',
    'app/ClubUnio/Resources/RepresentativeFields.php',
    'lang/de/representatives.php',
    'lang/en/representatives.php',
}


def sha(content):
    return hashlib.sha256(content).hexdigest()


def main():
    payload, pin = sys.argv[1:]
    payload = Path(payload)
    assert os.geteuid() == 0 and sha(payload.read_bytes()) == pin
    subprocess.run(['/usr/bin/python3', GATE, 'authorize', '--ticket', os.environ['CLUBUNIO_SVS_RELEASE_TICKET'],
                    '--command-json', json.dumps(['/usr/bin/python3', str(Path(__file__).resolve()), *sys.argv[1:]])],
                   check=True, capture_output=True)
    manifest = json.loads(payload.read_text())
    assert manifest['target'] == 'prod' and set(manifest['files']) == set(manifest['before']) == FILES
    files = {name: base64.b64decode(data, validate=True) for name, data in manifest['files'].items()}
    protected = ['.env', 'bootstrap/cache/config.php', 'composer.lock']
    before = {name: sha((ROOT / name).read_bytes()) for name in protected}
    os.umask(0o077)
    saved = Path(tempfile.mkdtemp(prefix='before-', dir=payload.parent))
    installed = []

    def run(command, data=None):
        result = subprocess.run(command, input=data, cwd=ROOT, capture_output=True, timeout=120)
        if result.returncode:
            (saved / 'private-error.log').write_bytes(result.stdout + result.stderr)
            raise RuntimeError('Native validation failed. Private diagnostics retained.')
        return result.stdout

    def replace(name, content):
        dest = ROOT / name
        temp = dest.with_name('.' + dest.name + '.u18-rights-next')
        assert not temp.exists()
        st = dest.stat()
        try:
            shutil.copy2(dest, temp)
            temp.write_bytes(content)
            os.chown(temp, st.st_uid, st.st_gid)
            acl = run(['getfacl', '-cp', str(dest)])
            run(['setfacl', '--set-file=-', str(temp)], acl)
            assert run(['getfacl', '-cp', str(temp)]) == acl
            os.replace(temp, dest)
        finally:
            if temp.exists():
                temp.unlink()

    for name, content in files.items():
        dest = ROOT / name
        assert not dest.is_symlink() and sha(dest.read_bytes()) == manifest['before'][name]
        backup = saved / name
        backup.parent.mkdir(parents=True, exist_ok=True)
        shutil.copy2(dest, backup)
        run([PHP, '-l'], content)
    try:
        for name, content in files.items():
            assert sha((ROOT / name).read_bytes()) == manifest['before'][name]
            replace(name, content)
            installed.append(name)
        qa = json.loads(run(['runuser', '-u', 'clubunio-prod', '--', PHP], (payload.parent / 'qa.php').read_bytes()))
        assert qa['read_only'] and qa['checks'] >= 17
        assert all(sha((ROOT / name).read_bytes()) == digest for name, digest in before.items())
        assert all(sha((ROOT / name).read_bytes()) == sha(content) for name, content in files.items())
        run(['systemctl', 'reload', 'php83rc-fpm'])
        run(['curl', '-fsS', '--max-time', '20', 'https://app.clubunio.com/up'])
        result = dict(qa, files=len(files), https_health=200, backup=str(saved))
        (payload.parent / 'native-proof.json').write_text(json.dumps(result, indent=2))
        print(json.dumps(result))
    except BaseException:
        for name in reversed(installed):
            assert sha((ROOT / name).read_bytes()) == sha(files[name])
            replace(name, (saved / name).read_bytes())
        run(['systemctl', 'reload', 'php83rc-fpm'])
        raise


if __name__ == '__main__':
    main()

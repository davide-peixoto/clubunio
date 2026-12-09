"""Code-only invoice presentation archive, promoted through the mandatory PROD gate."""
import hashlib, json, os, pwd, shutil, subprocess, sys
from pathlib import Path

HOME = Path('/root/clubunio-releases/legacy-invoice-archive-20261203')
APP = Path('/home/runcloud/webapps/ClubUnioProd')
PHP = '/RunCloud/Packages/php83rc/bin/php'
GATE = '/root/clubunio-svs-production/release-gate/prod-release-svs-gate.py'

def sha(path):
    return hashlib.sha256(path.read_bytes()).hexdigest()

def main():
    assert os.geteuid() == 0
    os.umask(0o077)
    subprocess.run(['/usr/bin/python3', GATE, 'authorize', '--ticket', os.environ['CLUBUNIO_SVS_RELEASE_TICKET'],
                    '--command-json', json.dumps(['/usr/bin/python3', *sys.argv])], check=True)
    manifest = json.loads((HOME/'manifest.json').read_text())
    assert json.loads((HOME/'copy-result.json').read_text())['passed']
    protected = {str(p): sha(p) for p in [APP/'.env', APP/'bootstrap/cache/config.php', APP/'bootstrap/cache/routes-v7.php']}
    for name, expected in manifest['baseline'].items():
        dest = APP/name
        assert (not dest.exists()) if expected is None else sha(dest) == expected
        assert sha(HOME/'files'/name) == manifest['files'][name]
        if name.endswith('.php'):
            subprocess.run([PHP, '-l', str(HOME/'files'/name)], check=True, stdout=subprocess.DEVNULL)
    backup = HOME/'before-prod'
    backup.mkdir(mode=0o700)
    changed = []
    try:
        for name in manifest['files']:
            dest = APP/name
            if dest.exists():
                prior = backup/name
                prior.parent.mkdir(parents=True, exist_ok=True)
                shutil.copy2(dest, prior)
                stat = dest.stat()
                owner, group, mode = stat.st_uid, stat.st_gid, stat.st_mode & 0o777
            else:
                owner, group, mode = 0, pwd.getpwnam('clubunio-prod').pw_gid, 0o640
            tmp = dest.with_name(dest.name+'.invoice-archive-next')
            assert not tmp.exists()
            if dest.exists():
                shutil.copy2(dest, tmp)  # Includes native POSIX ACLs, not just mode/uid/gid.
            tmp.write_bytes((HOME/'files'/name).read_bytes())
            os.chown(tmp, owner, group)
            os.chmod(tmp, mode)
            if dest.exists() and 'system.posix_acl_access' in os.listxattr(dest):
                assert os.getxattr(tmp, 'system.posix_acl_access') == os.getxattr(dest, 'system.posix_acl_access')
            tmp.replace(dest)
            changed.append(name)
        assert all(sha(Path(p)) == digest for p, digest in protected.items())
        subprocess.run(['systemctl', 'reload', 'php83rc-fpm'], check=True)
        subprocess.run(['runuser', '-u', 'clubunio-prod', '--', PHP, str(APP/'artisan'), 'list', '--raw'], check=True, stdout=subprocess.DEVNULL)
        subprocess.run(['curl', '--fail', '--silent', '--output', '/dev/null', 'https://app.clubunio.com/up'], check=True)
        (HOME/'applied.json').write_text(json.dumps({'passed': True, 'files': len(changed), 'database_writes': 0, 'config_unchanged': True}))
    except BaseException:
        for name in reversed(changed):
            dest = APP/name
            assert sha(dest) == manifest['files'][name]
            if manifest['baseline'][name] is None:
                dest.unlink()
            else:
                stat = dest.stat()
                shutil.copy2(backup/name, dest)
                os.chown(dest, stat.st_uid, stat.st_gid)
        subprocess.run(['systemctl', 'reload', 'php83rc-fpm'], check=True)
        raise

if __name__ == '__main__':
    main()

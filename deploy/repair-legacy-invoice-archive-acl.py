"""Restore only the six exact original ACLs lost by the initial archive file promotion."""
import base64, hashlib, json, os, subprocess, sys
from pathlib import Path

HOME = Path('/root/clubunio-releases/legacy-invoice-archive-acl-20261203')
APP = Path('/home/runcloud/webapps/ClubUnioProd')
GATE = '/root/clubunio-svs-production/release-gate/prod-release-svs-gate.py'

def sha(p):
    return hashlib.sha256(p.read_bytes()).hexdigest()

def main():
    assert os.geteuid() == 0
    os.umask(0o077)
    subprocess.run(['/usr/bin/python3', GATE, 'authorize', '--ticket', os.environ['CLUBUNIO_SVS_RELEASE_TICKET'],
                    '--command-json', json.dumps(['/usr/bin/python3', *sys.argv])], check=True)
    manifest = json.loads((HOME/'acl-manifest.json').read_text())
    assert len(manifest) == 6
    for name, row in manifest.items():
        dest = APP/name
        assert sha(dest) == row['deployed_sha256']
        assert sha(Path(row['before_image'])) == row['before_sha256']
        assert os.getxattr(row['before_image'], 'system.posix_acl_access') == base64.b64decode(row['original_acl'])
    for name, row in manifest.items():
        dest = APP/name
        os.setxattr(dest, 'system.posix_acl_access', base64.b64decode(row['original_acl']))
        assert sha(dest) == row['deployed_sha256']
        assert os.getxattr(dest, 'system.posix_acl_access') == base64.b64decode(row['original_acl'])
        subprocess.run(['runuser', '-u', 'clubunio-prod', '--', 'test', '-r', str(dest)], check=True)
    subprocess.run(['runuser', '-u', 'clubunio-prod', '--', '/RunCloud/Packages/php83rc/bin/php', str(APP/'artisan'), 'list', '--raw'], check=True, stdout=subprocess.DEVNULL)
    subprocess.run(['systemctl', 'reload', 'php83rc-fpm'], check=True)
    subprocess.run(['curl', '--fail', '--silent', '--output', '/dev/null', 'https://app.clubunio.com/up'], check=True)
    (HOME/'applied.json').write_text(json.dumps({'passed': True, 'original_acls_restored': 6,
        'content_unchanged': True, 'runtime_user_bootstrap_passed': True, 'health': 200, 'database_writes': 0}))

if __name__ == '__main__':
    main()

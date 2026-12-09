"""Read-only source/configuration pins for one reviewed material release; no secret contents exported."""
import hashlib
import json
import os
from pathlib import Path
import pwd
import socket
import sys
import tarfile

def main():
    assert os.geteuid() == 0 and len(sys.argv) == 3 and sys.argv[1] in ['dev', 'stage']
    target = sys.argv[1]
    upload = Path(sys.argv[2]).resolve()
    assert upload.name == 'material-inventory-' + target + '-20261201'
    host, link = ('svs-pi-server', '/var/www/svs-laravel/current') if target == 'dev' else ('vps.clubunio.com', '/home/runcloud/webapps/ClubUnioStage')
    assert socket.gethostname() == host or socket.getfqdn() == host
    root = Path(link).resolve()
    paths = json.loads((upload / 'paths.json').read_text())
    assert 1 <= len(paths) <= 80 and len(set(paths)) == len(paths)
    def digest(p): return hashlib.sha256(p.read_bytes()).hexdigest() if p.is_file() else None
    original = {}
    with tarfile.open(upload / 'native-sources.tar', 'w') as archive:
        for name in paths:
            relative = Path(name)
            assert not relative.is_absolute() and '..' not in relative.parts and relative.parts[0] in ['app', 'database', 'lang', 'public', 'resources', 'routes', 'tools']
            source = root / relative
            assert not source.is_symlink() and source.resolve().is_relative_to(root)
            original[name] = digest(source)
            if source.is_file(): archive.add(source, arcname=name, recursive=False)
    protected = {name: digest(root / name) for name in ['.env', 'bootstrap/cache/config.php', 'composer.lock']}
    config_owner = (root / 'bootstrap/cache/config.php').stat().st_uid
    runtime = 'www-data' if target == 'dev' else pwd.getpwuid(config_owner).pw_name
    result = {'target': target, 'root': str(root), 'baseline': original, 'protected': protected, 'runtime_user': runtime}
    (upload / 'baseline.json').write_text(json.dumps(result, indent=2))
    parent = upload.stat()
    for name in ['baseline.json', 'native-sources.tar']:
        os.chmod(upload / name, 0o600)
        os.chown(upload / name, parent.st_uid, parent.st_gid)
    print(json.dumps({'target': target, 'files_pinned': len(paths)}))

if __name__ == '__main__':
    main()

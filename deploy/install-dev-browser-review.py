"""DEV-only browser acceptance fix: material modal wrapper and DE/EN empty states."""
import hashlib
import json
import os
from pathlib import Path
import shutil
import socket
import subprocess
import tarfile

HOME = Path('/root/dev-browser-review-20261201')
CURRENT = Path('/var/www/svs-laravel/current')

def sha(path):
    return hashlib.sha256(path.read_bytes()).hexdigest() if path.is_file() else None

def main():
    assert os.geteuid() == 0 and socket.gethostname() == 'svs-pi-server'
    os.umask(0o077)
    root = CURRENT.resolve()
    baseline = json.loads((HOME / 'baseline.json').read_text())
    manifest = json.loads((HOME / 'manifest.json').read_text())
    assert set(manifest) == {'app/ClubUnio/Resources/TeamMaterialResource.php', 'resources/views/clubunio/team-material/lookups.blade.php', 'lang/de/team_material.php', 'lang/en/team_material.php'}
    assert str(root) == baseline['release'] and not (HOME / 'installed.json').exists()
    assert not (root / 'storage/framework/down').exists()
    for name, digest in {**baseline['files'], **baseline['protected']}.items():
        assert sha(root / name) == digest, 'Concurrent native change: ' + name
    candidate = HOME / 'candidate'
    with tarfile.open(HOME / 'payload.tar.gz') as archive:
        assert set(archive.getnames()) == set(manifest)
        for member in archive.getmembers():
            assert member.isfile() and not Path(member.name).is_absolute() and '..' not in Path(member.name).parts
        archive.extractall(candidate, filter='data')
    def run(args):
        result = subprocess.run(args, cwd=root, capture_output=True)
        if result.returncode:
            with (HOME / 'private-errors.log').open('ab') as log: log.write(result.stdout + result.stderr)
            raise RuntimeError('DEV command failed: ' + Path(args[0]).name)
        return result.stdout.decode().strip()
    for name, digest in manifest.items():
        assert sha(candidate / name) == digest
        if name.endswith('.php'): run(['php', '-l', str(candidate / name)])
        old = root / name
        if old.exists():
            saved = HOME / 'before' / name; saved.parent.mkdir(parents=True, exist_ok=True)
            shutil.copy2(old, saved)
    def install(name, source):
        target = root / name
        missing = []; directory = target.parent
        while not directory.exists():
            assert directory.is_relative_to(root)
            missing.append(directory); directory = directory.parent
        for directory in reversed(missing):
            directory.mkdir(); os.chmod(directory, 0o750); os.chown(directory, 33, 33)
        stat = target.stat() if target.exists() else None
        temporary = target.with_name(target.name + '.contribution-next')
        assert not temporary.exists()
        shutil.copyfile(source, temporary)
        os.chmod(temporary, stat.st_mode & 0o777 if stat else 0o644)
        os.chown(temporary, stat.st_uid if stat else 33, stat.st_gid if stat else 33)
        os.replace(temporary, target)
    try:
        for name in manifest: install(name, candidate / name)
        run(['runuser', '-u', 'www-data', '--', 'php', 'artisan', 'view:cache'])
        run(['php-fpm8.3', '-t'])
        run(['systemctl', 'reload', 'php8.3-fpm'])
        for name, digest in baseline['protected'].items(): assert sha(root / name) == digest
        assert all(sha(root / name) == digest for name, digest in manifest.items())
        proof = {'target': 'dev', 'files': len(manifest), 'protected_unchanged': True, 'authorization_scope_batched': True}
        (HOME / 'installed.json').write_text(json.dumps(proof, indent=2))
        print(json.dumps(proof))
    except Exception:
        for name, digest in baseline['files'].items():
            if digest is not None: install(name, HOME / 'before' / name)
            elif (root / name).exists(): (root / name).unlink()
        run(['runuser', '-u', 'www-data', '--', 'php', 'artisan', 'view:cache'])
        run(['systemctl', 'reload', 'php8.3-fpm'])
        raise

if __name__ == '__main__': main()

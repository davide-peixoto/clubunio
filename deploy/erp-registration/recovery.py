"""Extend the existing encrypted recovery archive. No new Drive destination."""
from pathlib import Path
import hashlib, io, json, os, runpy, socket, subprocess, sys, tarfile, tempfile

ROOTS = ('etc/clubunio-erp-registration', 'var/lib/clubunio-erp-registration')
KEYFILE = ROOTS[0] + '/registrar.json'
SCRIPT = Path('/usr/local/sbin/clubunio-postgresql-backup.py')
OLD = '50420d93869e1f2ced5d7163e322176e6f04c8c768f6b1b1602782630ec2daa9'
GATE = '/root/clubunio-svs-production/release-gate/prod-release-svs-gate.py'


def require(condition):
    if not condition:
        raise ValueError('Recovery condition failed')


def inventory(base):
    files = {}
    for root in ROOTS:
        folder = base / root
        require(folder.is_dir() and not folder.is_symlink())
        for item in [folder, *folder.rglob('*')]:
            st = item.lstat()
            require(st.st_uid == os.getuid() and not st.st_mode & 0o077)
            require(not item.is_symlink() and (item.is_file() or item.is_dir()))
            if item.is_file():
                require(st.st_nlink == 1)
                files[item.relative_to(base).as_posix()] = item.read_bytes()
    require(files.get(KEYFILE) and json.loads(files[KEYFILE]))
    return files


def restore(data, base):
    expected = inventory(base)
    with tempfile.TemporaryDirectory() as tmp, tarfile.open(fileobj=io.BytesIO(data), mode='r:gz') as archive:
        seen = set()
        for entry in archive:
            if not any(entry.name == root or entry.name.startswith(root + '/') for root in ROOTS):
                continue
            require(entry.name not in seen and '..' not in Path(entry.name).parts)
            seen.add(entry.name)
            if entry.isdir():
                continue
            require(entry.isfile() and entry.name in expected and not entry.mode & 0o077)
            path = Path(tmp) / entry.name
            path.parent.mkdir(parents=True, exist_ok=True, mode=0o700)
            with path.open('xb') as out:
                out.write(archive.extractfile(entry).read())
            require(path.read_bytes() == expected[entry.name])
        require(set(expected).union(ROOTS) <= seen)
    return len(expected)


def install():
    home = Path(__file__).resolve().parent
    subprocess.run(['/usr/bin/python3', GATE, 'authorize', '--ticket', os.environ['CLUBUNIO_SVS_RELEASE_TICKET'],
                    '--command-json', json.dumps(['/usr/bin/python3'] + sys.argv)], check=True)
    original = SCRIPT.read_bytes()
    require(hashlib.sha256(original).hexdigest() == OLD and not SCRIPT.is_symlink())
    text = original.decode()
    marker = '    private_paths = ['
    require(text.count(marker) == 1)
    extension = """    for registration_root in %r:
        directory = Path('/') / registration_root
        if not directory.is_dir():
            raise ValueError('Missing registration directory')
        for item in [directory, *directory.rglob('*')]:
            st = item.lstat()
            if (item.is_symlink() or st.st_uid or st.st_mode & 0o077
                    or not (item.is_dir() or (item.is_file() and st.st_nlink == 1))):
                raise ValueError('Registration file protection')
    if not json.loads(Path('/%s').read_bytes()):
        raise ValueError('Missing registration data')
    private_paths = %r + [""" % (ROOTS, KEYFILE, list(ROOTS))
    candidate = text.replace(marker, extension)
    compile(candidate, str(SCRIPT), 'exec')
    inventory(Path('/'))
    with (home / 'backup.before').open('xb') as out:
        out.write(original)
    with tempfile.NamedTemporaryFile(dir=SCRIPT.parent, delete=False) as out:
        out.write(candidate.encode())
        os.fchmod(out.fileno(), 0o700)
    os.replace(out.name, SCRIPT)


def verify():
    drive = runpy.run_path('/usr/local/sbin/clubunio-gdrive-backup.py')
    pg = runpy.run_path(str(SCRIPT))
    manifest, folder = drive['snapshot']()
    name = 'identity-and-private-material.enc'
    data = drive['rclone']('cat', drive['REMOTE'] + '/' + folder.name + '/' + name)
    require(hashlib.sha256(data).hexdigest() == manifest['files'][name]['sha256'])
    plain = pg['run'](['openssl','enc','-d','-aes-256-cbc','-pbkdf2','-iter','200000',
                       '-pass','file:' + str(pg['KEY'])], data)
    print(json.dumps(dict(snapshot=folder.name, restored=restore(plain, Path('/')))))


if __name__ == '__main__':
    os.umask(0o077)
    require(os.getuid() == 0 and socket.getfqdn() == 'vps.clubunio.com')
    if sys.argv[1:] == ['verify']:
        verify()
    else:
        require(len(sys.argv) == 1)
        install()

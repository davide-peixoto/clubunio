"""Four-file registration UI release; no database, rights or environment changes."""
import hashlib
import io
import json
import os
from pathlib import Path
import shutil
import subprocess
import sys
import tarfile
import time

PINS = {
    'app/ClubUnio/Resources/RegistrationFields.php': '065472ec278adb874cadc660d88c337272aed6090f6c5048fb961315e994a5e5',
    'app/ClubUnio/Resources/RegistrationResource.php': '77ac5f529020857bb884e99baea817abdd3a5acbb90f413f5afcaf084263c6a2',
}
KEYS = [
    'Anmeldedaten bearbeiten',
    'Die gespeicherte Auswahl ist nicht mehr im Katalog vorhanden. Bitte erneut auswählen; es wurden keine Daten automatisch geändert.',
]


def sha(data):
    return hashlib.sha256(data).hexdigest()


def package(path):
    root = Path(__file__).resolve().parent.parent
    entries = {name: (root/name).read_text(encoding='utf-8').replace('clubora.', 'clubunio.').encode() for name in PINS}
    for locale in ['de', 'en']:
        values = json.loads((root/'lang'/f'{locale}.json').read_text(encoding='utf-8'))
        entries[f'lang/{locale}.json'] = json.dumps({key: values[key] for key in KEYS}, ensure_ascii=False).encode()
    entries['manifest.json'] = json.dumps({name: sha(data) for name, data in entries.items()}).encode()
    assert not path.exists()
    with tarfile.open(path, 'w') as archive:
        for name, data in entries.items():
            info = tarfile.TarInfo(name)
            info.size = len(data)
            info.mode = 0o600
            archive.addfile(info, io.BytesIO(data))
    print(json.dumps({'package': str(path), 'files': len(entries) - 1}))


def install(target, mode, payload):
    import fcntl
    assert os.geteuid() == 0 and target in ['dev', 'stage', 'prod'] and mode in ['check', 'apply']
    root = (Path('/var/www/svs-laravel/current') if target == 'dev' else Path('/home/runcloud/webapps/ClubUnio' + target.capitalize())).resolve()
    if target == 'dev':
        assert root.is_relative_to('/var/www/svs-laravel/releases')
    else:
        assert root == Path('/home/runcloud/webapps/ClubUnio' + target.capitalize())
    assert (root/'artisan').is_file() and not (root/'storage/framework/down').exists()
    php = '/usr/bin/php' if target == 'dev' else '/RunCloud/Packages/php83rc/bin/php'
    os.umask(0o077)
    lock = Path('/var/lock/clubunio-registration-form-' + target + '.lock').open('w')
    fcntl.flock(lock, fcntl.LOCK_EX | fcntl.LOCK_NB)
    with tarfile.open(payload) as archive:
        manifest = json.load(archive.extractfile('manifest.json'))
        assert set(manifest) == set(PINS) | {'lang/de.json', 'lang/en.json'}
        entries = {name: archive.extractfile(name).read() for name in manifest}
    assert all(sha(entries[name]) == digest for name, digest in manifest.items())
    protected = {name: sha((root/name).read_bytes()) for name in ['.env', '.env.postgresql.local', 'bootstrap/cache/config.php', 'composer.lock'] if (root/name).exists()}
    original, candidate = {}, {}
    for name, data in entries.items():
        path = root/name
        assert not path.is_symlink() and path.resolve().is_relative_to(root)
        original[name] = path.read_bytes()
        if name in PINS:
            assert sha(original[name]) in [PINS[name], manifest[name]], 'Concurrent/native change: ' + name
            candidate[name] = data
        else:
            values, patch = json.loads(original[name]), json.loads(data)
            assert set(patch) == set(KEYS)
            assert all(key not in values or values[key] == value for key, value in patch.items()), 'Translation conflict'
            values.update(patch)
            candidate[name] = (json.dumps(values, ensure_ascii=False, indent=4) + '\n').encode()
    report = {'target': target, 'mode': mode, 'files': len(candidate), 'ddl': 0, 'data_changes': 0,
              'hashes': {name: sha(data) for name, data in candidate.items()}}
    if mode == 'check':
        print(json.dumps(report))
        return
    base = Path('/var/backups') if target == 'dev' else Path('/root/clubunio-releases')
    backup = base/('registration-form-' + target + '-20261202-' + str(time.time_ns()))
    backup.mkdir(mode=0o700)
    acls = {}
    def attributes(path):
        stat = path.stat()
        return (stat.st_uid, stat.st_gid, stat.st_mode,
                {key: os.getxattr(path, key) for key in os.listxattr(path)})

    for name, data in candidate.items():
        before, after = backup/'before'/name, backup/'candidate'/name
        before.parent.mkdir(parents=True, exist_ok=True)
        after.parent.mkdir(parents=True, exist_ok=True)
        shutil.copy2(root/name, before)
        after.write_bytes(data)
        acls[name] = attributes(root/name)
        if name.endswith('.php'):
            subprocess.run([php, '-l', str(after)], check=True, capture_output=True)

    def put(name, data):
        path = root/name
        temp = path.with_name('.' + path.name + '.registration-next')
        assert not temp.exists()
        shutil.copy2(path, temp)
        stat = path.stat()
        os.chown(temp, stat.st_uid, stat.st_gid)
        temp.write_bytes(data)
        os.replace(temp, path)

    installed = []
    try:
        for name in candidate:
            assert (root/name).read_bytes() == original[name], 'Concurrent write: ' + name
            put(name, candidate[name]); installed.append(name)
            assert attributes(root/name) == acls[name], 'ACL changed'
        assert all(sha((root/name).read_bytes()) == pin for name, pin in protected.items()), 'Protected file changed'
        report.update({'backup': str(backup), 'protected_files_unchanged': True, 'acl_preserved': True})
        (backup/'installed.json').write_text(json.dumps(report, indent=2) + '\n')
        print(json.dumps(report))
    except BaseException:
        for name in reversed(installed):
            if (root/name).read_bytes() == candidate[name]: put(name, original[name])
        raise


if __name__ == '__main__':
    if sys.argv[1] == 'package':
        package(Path(sys.argv[2]))
    else:
        install(*sys.argv[1:])

"""One explicit DEV-only source installation, preserving native configuration and rollback evidence."""
import hashlib
import json
import os
from pathlib import Path
import re
import shutil
import socket
import subprocess
import sys
import tarfile
import time

RELEASE = Path('/var/www/svs-laravel/releases/20261128-clubunio-bexio-members-v1')
FEATURE_COMMIT = '0c3cc71c5ed32e55e4242942d50d6020fe29648c'
UPLOAD_PATTERN = r'/home/admin/team-training-cancellations-dev-20261201-[0-9]+'
BACKUP_PREFIX = '/root/team-training-cancellations-dev-20261201-'
FILES = [
    'app/ClubUnio/Services/TeamTrainingOccurrenceService.php',
    'lang/de/team_training_occurrences.php',
    'lang/en/team_training_occurrences.php',
    'app/ClubUnio/Services/PitchPlanningService.php',
    'app/ClubUnio/Services/TeamPlanningService.php',
    'tools/team-training-cancellations-dev-qa.php',
]


def digest(path):
    return hashlib.sha256(path.read_bytes()).hexdigest() if path.is_file() else None


def main():
    assert os.geteuid() == 0 and socket.gethostname() == 'svs-pi-server' and len(sys.argv) in [2, 3]
    preflight = len(sys.argv) == 3 and sys.argv[2] == '--preflight'
    verify = len(sys.argv) == 3 and sys.argv[2] == '--verify'
    assert len(sys.argv) == 2 or preflight or verify
    upload = Path(sys.argv[1])
    assert re.fullmatch(UPLOAD_PATTERN, str(upload))
    assert upload.resolve() == upload and Path('/var/www/svs-laravel/current').resolve() == RELEASE
    assert not (RELEASE / 'storage/framework/down').exists(), 'Do not overlap another maintenance operation.'
    baseline = json.loads((upload / 'baseline.json').read_text())
    manifest = json.loads((upload / 'manifest.json').read_text())
    assert baseline['release'] == str(RELEASE) and list(manifest) == FILES and set(baseline['files']) == set(FILES)
    assert baseline['feature_commit'] == FEATURE_COMMIT
    assert set(baseline['protected']) == {'.env', 'bootstrap/cache/config.php', 'composer.lock'}
    for name, value in baseline['protected'].items():
        assert name in ['.env', 'bootstrap/cache/config.php', 'composer.lock'] and digest(RELEASE / name) == value
    if verify:
        assert all(digest(RELEASE / name) == manifest[name] for name in FILES)
        print(json.dumps({'verified': True, 'files': len(FILES), 'configuration_unchanged': True}))
        return
    for name in FILES:
        target = RELEASE / name
        assert not target.is_symlink() and target.resolve().is_relative_to(RELEASE)
        assert digest(target) == baseline['files'][name], 'Concurrent source update: ' + name
    backup = Path(BACKUP_PREFIX + str(time.time_ns()))
    backup.mkdir(mode=0o700)
    shutil.copy2(upload / 'baseline.json', backup / 'baseline.json')
    shutil.copy2(upload / 'manifest.json', backup / 'manifest.json')
    original = {}
    with tarfile.open(upload / 'payload.tar.gz', 'r:gz') as archive:
        assert [member.name for member in archive.getmembers()] == FILES
        for member in archive.getmembers():
            assert member.isfile() and member.size < 250000
            data = archive.extractfile(member).read()
            assert hashlib.sha256(data).hexdigest() == manifest[member.name]
            candidate = backup / 'candidate' / member.name
            candidate.parent.mkdir(parents=True, exist_ok=True)
            candidate.write_bytes(data)
            subprocess.run(['php', '-l', str(candidate)], check=True, stdout=subprocess.DEVNULL)
    anchor = (RELEASE / 'app/ClubUnio/Services/TeamPlanningService.php').stat()
    for name in FILES:
        target = RELEASE / name
        if target.exists():
            stat = target.stat()
            original[name] = [stat.st_uid, stat.st_gid, stat.st_mode & 0o777]
            saved = backup / 'before' / name
            saved.parent.mkdir(parents=True, exist_ok=True)
            shutil.copy2(target, saved)
        else:
            original[name] = None
    (backup / 'metadata.json').write_text(json.dumps(original, indent=2))
    if preflight:
        candidate_root = Path('/var/tmp/clubunio-training-candidate-' + str(time.time_ns()))
        candidate_root.mkdir(mode=0o750)
        os.chown(candidate_root, anchor.st_uid, anchor.st_gid)
        for name in FILES + ['manifest.json']:
            target = candidate_root / name
            target.parent.mkdir(parents=True, exist_ok=True)
            parent = target.parent
            while parent.is_relative_to(candidate_root):
                os.chown(parent, anchor.st_uid, anchor.st_gid)
                os.chmod(parent, 0o750)
                parent = parent.parent
            source = upload / name if name == 'manifest.json' else backup / 'candidate' / name
            shutil.copyfile(source, target)
            os.chown(target, anchor.st_uid, anchor.st_gid)
            os.chmod(target, 0o640)
        print(json.dumps({'preflight_only': True, 'candidate': str(candidate_root), 'sources_unchanged': True}))
        return
    changed = []
    maintenance = False
    try:
        subprocess.run(['sudo', '-n', '-u', 'www-data', 'php', 'artisan', 'down', '--retry=10'], cwd=RELEASE,
                       check=True, stdout=subprocess.DEVNULL)
        maintenance = True
        for name in FILES:
            assert Path('/var/www/svs-laravel/current').resolve() == RELEASE
            target = RELEASE / name
            assert digest(target) == baseline['files'][name]
            temp = target.with_name('.' + target.name + '.training-deploy')
            assert not temp.exists() and not temp.is_symlink()
            shutil.copyfile(backup / 'candidate' / name, temp)
            uid, gid, mode = original[name] or [anchor.st_uid, anchor.st_gid, 0o640]
            os.chown(temp, uid, gid)
            os.chmod(temp, mode)
            os.replace(temp, target)
            changed.append(name)
            assert digest(target) == manifest[name]
        qa = subprocess.run(['sudo', '-n', '-u', 'www-data', 'timeout', '--signal=TERM', '--kill-after=5s', '120s',
                             'php', 'tools/team-training-cancellations-dev-qa.php', 'dev', 'smoke'],
                            cwd=RELEASE, capture_output=True, text=True, timeout=135)
        (backup / 'qa.stdout').write_text(qa.stdout)
        (backup / 'qa.stderr').write_text(qa.stderr)
        assert qa.returncode == 0, 'Native QA failed; see private backup evidence.'
        qa_result = json.loads(qa.stdout)
        assert qa_result['target'] == 'dev' and qa_result['rollback'] is True and qa_result['provider_calls'] is False
        assert qa_result.get('fixtures_only') is False
        assert qa_result.get('smoke') is True and qa_result.get('candidate_verified') is False
        assert {'dated_pitch_capacity_freed', 'native_ownership_proof', 'occupied_A_all_writes_rolled_back'} <= set(qa_result['checks'])
        for name, value in baseline['protected'].items():
            assert digest(RELEASE / name) == value, 'Concurrent configuration change; no configuration overwritten.'
        subprocess.run(['php-fpm8.3', '-t'], check=True, stdout=subprocess.DEVNULL)
        subprocess.run(['systemctl', 'reload', 'php8.3-fpm'], check=True)
        subprocess.run(['systemctl', 'is-active', '--quiet', 'php8.3-fpm'], check=True)
        assert all(digest(RELEASE / name) == manifest[name] for name in FILES)
    except BaseException:
        for name in reversed(changed):
            target = RELEASE / name
            assert digest(target) == manifest[name], 'Concurrent update during rollback: ' + name
            if original[name] is None:
                target.unlink()
            else:
                temp = target.with_name('.' + target.name + '.training-rollback')
                shutil.copy2(backup / 'before' / name, temp)
                os.chown(temp, original[name][0], original[name][1])
                os.replace(temp, target)
        subprocess.run(['systemctl', 'reload', 'php8.3-fpm'], check=False)
        print(json.dumps({'installed': False, 'rolled_back': True, 'evidence': str(backup)}))
        raise
    finally:
        if maintenance:
            subprocess.run(['sudo', '-n', '-u', 'www-data', 'php', 'artisan', 'up'], cwd=RELEASE,
                           check=True, stdout=subprocess.DEVNULL)
    receipt = {'installed': True, 'files': len(FILES), 'backup': str(backup),
               'qa': qa_result, 'configuration_unchanged': True}
    (backup / 'installed.json').write_text(json.dumps(receipt, indent=2))
    print(json.dumps(receipt))


if __name__ == '__main__':
    main()

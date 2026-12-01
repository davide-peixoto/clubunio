"""Pinned DEV-only UI install with source backup, render proof and automatic rollback."""
import grp
import argparse
import hashlib
import json
import os
from pathlib import Path
import pwd
import shutil
import socket
import subprocess
import tarfile

HOME = Path('/root/clubunio-platform-redesign-20261201')
CURRENT = Path('/var/www/svs-laravel/current')

def sha(path):
    return hashlib.sha256(path.read_bytes()).hexdigest() if path.is_file() else None

def run(args):
    result = subprocess.run(args, cwd=CURRENT.resolve(), capture_output=True)
    if result.returncode:
        with (HOME/'private-errors.log').open('ab') as log:
            log.write(result.stdout+result.stderr+b'\n')
        raise RuntimeError('DEV command failed: '+Path(args[0]).name)
    return result.stdout

def artisan(command):
    return run(['runuser','-u','www-data','--','php',str(CURRENT.resolve()/'artisan'),command])

def main():
    global HOME
    parser = argparse.ArgumentParser()
    parser.add_argument('--refinement', action='store_true')
    args = parser.parse_args()
    if args.refinement: HOME = HOME/'refinement-1'
    assert os.geteuid() == 0 and socket.gethostname() == 'svs-pi-server'
    os.umask(0o077)
    baseline = json.loads((HOME/'baseline.json').read_text())
    manifest = json.loads((HOME/'manifest.json').read_text())
    app = CURRENT.resolve()
    assert str(app) == baseline['release']
    assert not (HOME/'before.json').exists(), 'Existing attempt; review backup before retry'
    assert not (app/'storage/framework/down').exists()
    for name, digest in {**baseline['files'], **baseline['protected']}.items():
        assert sha(app/name) == digest, 'Live source changed: '+name
    candidate = HOME/'candidate'
    candidate.mkdir(mode=0o700)
    with tarfile.open(HOME/'redesign.tar.gz') as archive:
        assert {m.name for m in archive.getmembers()} == set(manifest)
        for member in archive.getmembers():
            assert member.isfile() and not member.name.startswith('/') and '..' not in Path(member.name).parts
            assert member.name.startswith(('app/ClubUnio/Http/','resources/','public/css/','public/js/','lang/'))
            target = candidate/member.name
            target.parent.mkdir(parents=True, exist_ok=True)
            target.write_bytes(archive.extractfile(member).read())
            assert sha(target) == manifest[member.name]
            if target.suffix == '.php': run(['php','-l',str(target)])
    before = {}
    for name in manifest:
        target = app/name
        assert not target.is_symlink()
        before[name] = {'sha256':sha(target)}
        if target.is_file():
            stat = target.stat()
            before[name].update(uid=stat.st_uid, gid=stat.st_gid, mode=stat.st_mode & 0o777)
            backup = HOME/'before'/name
            backup.parent.mkdir(parents=True, exist_ok=True)
            shutil.copy2(target, backup)
    (HOME/'before.json').write_text(json.dumps(before, indent=2))
    entered = False
    try:
        artisan('down'); entered = True
        for name in sorted(manifest, key=lambda n:(before[n]['sha256'] is not None,n)):
            target = app/name
            assert target.parent.is_dir(), 'Unexpected missing source directory'
            temporary = target.with_name(target.name+'.redesign-next')
            assert not temporary.exists()
            shutil.copyfile(candidate/name, temporary)
            info = before[name]
            os.chown(temporary, info.get('uid',pwd.getpwnam('admin').pw_uid),info.get('gid',grp.getgrnam('www-data').gr_gid))
            os.chmod(temporary,info.get('mode',0o640))
            os.replace(temporary,target)
        artisan('view:cache')
        render = json.loads(run(['runuser','-u','www-data','--','php',str(app/'tools/owner-platform-render-dev-qa.php'),str(app),'clubunio_dev']))
        assert render.get('ok') is True and render.get('rollback') is True
        for name, digest in baseline['protected'].items(): assert sha(app/name) == digest
        for name, digest in manifest.items(): assert sha(app/name) == digest
        run(['systemctl','reload','php8.3-fpm'])
        artisan('up'); entered = False
        report = {'installed':True,'files':len(manifest),'release':str(app),'render':render,'protected_unchanged':True,'migrations':0}
        (HOME/'complete.json').write_text(json.dumps(report,indent=2))
        print(json.dumps(report))
    except BaseException:
        if entered:
            for name, info in before.items():
                target = app/name
                if info['sha256'] is None: target.unlink(missing_ok=True)
                else:
                    shutil.copy2(HOME/'before'/name,target)
                    os.chown(target,info['uid'],info['gid']); os.chmod(target,info['mode'])
            artisan('view:clear'); artisan('view:cache')
            run(['systemctl','reload','php8.3-fpm']); artisan('up')
            (HOME/'rollback-complete').touch()
        raise

if __name__ == '__main__': main()

"""Install a hashed, reviewed Owner delta on the DEV Pi; never touch other instances."""
import argparse
import grp
import hashlib
import json
import os
from pathlib import Path
import pwd
import shutil
import socket
import subprocess
import tarfile

HOME=Path('/root/clubunio-owner-platform-20261201')
CURRENT=Path('/var/www/svs-laravel/current')

def sha(path):
    return hashlib.sha256(path.read_bytes()).hexdigest() if path.is_file() else None

def run(args, user=None):
    if user: args=['runuser','-u',user,'--']+args
    result=subprocess.run(args,capture_output=True,cwd=str(CURRENT.resolve()))
    if result.returncode:
        with (HOME/'private-errors.log').open('ab') as log: log.write(result.stdout+result.stderr+b'\n')
        raise RuntimeError('DEV command failed: '+Path(args[0]).name)
    return result.stdout

def pinned(baseline):
    assert str(CURRENT.resolve())==baseline['previous'],'DEV release changed; review again'
    app=CURRENT.resolve()
    for name,value in baseline['files'].items():
        assert sha(app/name)==value,'Live file changed: '+name
    for name,value in baseline['protected'].items():
        assert sha(app/name)==value,'Protected source changed: '+name

def snapshot():
    assert not (HOME/'before.json').exists(),'Snapshot already exists'
    baseline=json.loads((HOME/'baseline.json').read_text())
    pinned(baseline)
    manifest=json.loads((HOME/'manifest.json').read_text())
    candidate=HOME/'candidate'
    assert not candidate.exists()
    candidate.mkdir(mode=0o700)
    with tarfile.open(HOME/'owner-dev.tar.gz') as archive:
        members=archive.getmembers()
        assert {m.name for m in members}==set(manifest)
        for member in members:
            assert member.isfile() and not member.name.startswith('/') and '..' not in Path(member.name).parts
            assert member.name.startswith(('app/','bootstrap/','lang/','routes/','resources/','public/','database/clubunio/','tools/','deploy/'))
            target=candidate/member.name
            target.parent.mkdir(parents=True,exist_ok=True)
            target.write_bytes(archive.extractfile(member).read())
            assert sha(target)==manifest[member.name]
    app=CURRENT.resolve()
    before={}
    for name in manifest:
        target=app/name
        assert not target.is_symlink(),'Unexpected target link: '+name
        if name not in baseline['files']: assert not target.exists(),'Unexpected existing helper: '+name
        before[name]={'sha256':sha(target)}
        if target.is_file():
            stat=target.stat()
            before[name].update(uid=stat.st_uid,gid=stat.st_gid,mode=stat.st_mode & 0o777)
            backup=HOME/'before'/name
            backup.parent.mkdir(parents=True,exist_ok=True)
            shutil.copy2(target,backup)
        if target.suffix=='.php': run(['php','-l',str(candidate/name)])
    shutil.copytree(app/'bootstrap/cache',HOME/'cache-before')
    cache_attributes={p.name:{'uid':p.stat().st_uid,'gid':p.stat().st_gid,'mode':p.stat().st_mode & 0o777}
        for p in (app/'bootstrap/cache').iterdir() if p.is_file()}
    (HOME/'cache-attributes.json').write_text(json.dumps(cache_attributes,indent=2))
    (HOME/'before.json').write_text(json.dumps(before,indent=2))
    print(json.dumps({'snapshot_ok':True,'files':len(manifest),'php_lint':True,'release':str(app)}))

def restore(before):
    app=CURRENT.resolve()
    for name,info in before.items():
        target=app/name
        if info['sha256'] is None:
            if target.is_file(): target.unlink()
        else:
            shutil.copy2(HOME/'before'/name,target)
            os.chown(target,info['uid'],info['gid']); os.chmod(target,info['mode'])
    for file in (app/'bootstrap/cache').iterdir():
        if file.is_file() and file.name!='.gitignore': file.unlink()
    for file in (HOME/'cache-before').iterdir():
        if file.is_file():
            target=app/'bootstrap/cache'/file.name
            shutil.copy2(file,target)
            attributes=json.loads((HOME/'cache-attributes.json').read_text())[file.name]
            os.chown(target,attributes['uid'],attributes['gid']); os.chmod(target,attributes['mode'])
    run(['php',str(app/'artisan'),'view:clear'],user='www-data')
    run(['php',str(app/'artisan'),'view:cache'],user='www-data')
    run(['systemctl','reload','php8.3-fpm'])
    run(['php',str(app/'artisan'),'up'],user='www-data')

def apply(retry=False):
    if (HOME/'apply-started').exists():
        assert retry and (HOME/'source-rollback-complete').exists() and not (HOME/'complete.json').exists(),'Existing attempt; inspect rollback evidence first'
    baseline=json.loads((HOME/'baseline.json').read_text())
    pinned(baseline)
    app=CURRENT.resolve()
    before=json.loads((HOME/'before.json').read_text())
    manifest=json.loads((HOME/'manifest.json').read_text())
    proof=json.loads((HOME/'ddl-applied.json').read_text())
    assert proof.get('database')=='clubunio_dev' and proof.get('migrations')==5 and proof.get('backup_verified') is True
    assert not (app/'storage/framework/down').exists(),'DEV already in maintenance'
    for name in manifest:
        assert sha(app/name)==before[name]['sha256'],'File changed since snapshot: '+name
    (HOME/'apply-started').touch()
    entered=False
    try:
        run(['php',str(app/'artisan'),'down','--retry=30'],user='www-data'); entered=True
        # New dependencies first, then atomic replacement of existing classes.
        for name in sorted(manifest,key=lambda n:(before[n]['sha256'] is not None,n)):
            target=app/name
            missing=[]; parent=target.parent
            while not parent.exists(): missing.append(parent); parent=parent.parent
            for parent in reversed(missing):
                parent.mkdir(mode=0o755); os.chown(parent,pwd.getpwnam('admin').pw_uid,grp.getgrnam('www-data').gr_gid)
            temp=target.with_name(target.name+'.owner-next')
            assert not temp.exists()
            shutil.copyfile(HOME/'candidate'/name,temp)
            info=before[name]
            os.chown(temp,info.get('uid',pwd.getpwnam('admin').pw_uid),info.get('gid',grp.getgrnam('www-data').gr_gid))
            os.chmod(temp,info.get('mode',0o644)); os.replace(temp,target)
        for name,value in manifest.items(): assert sha(app/name)==value
        run(['php',str(app/'artisan'),'route:cache'],user='www-data')
        run(['php',str(app/'artisan'),'view:cache'],user='www-data')
        reports={}
        reports['platform']=json.loads(run(['php',str(app/'tools/owner-platform-dev-qa.php'),str(app),'clubunio_dev','clubunio'],user='www-data'))
        (HOME/'qa-platform.json').write_text(json.dumps(reports['platform'],indent=2))
        reports['support']=json.loads(run(['php',str(app/'tools/owner-support-dev-qa.php')],user='www-data'))
        (HOME/'qa-support.json').write_text(json.dumps(reports['support'],indent=2))
        reports['render']=json.loads(run(['php',str(app/'tools/owner-platform-render-dev-qa.php'),str(app),'clubunio_dev'],user='www-data'))
        assert all(r.get('ok') for r in reports.values())
        for name,value in baseline['protected'].items(): assert sha(app/name)==value,'Protected config changed: '+name
        run(['systemctl','reload','php8.3-fpm'])
        run(['php',str(app/'artisan'),'up'],user='www-data')
        entered=False
        (HOME/'runtime-qa.json').write_text(json.dumps(reports,indent=2))
        report={'installed':True,'files':len(manifest),'release':str(app),'checks':{k:v['checks'] if isinstance(v['checks'],int) else len(v['checks']) for k,v in reports.items()},'protected_unchanged':True}
        (HOME/'complete.json').write_text(json.dumps(report,indent=2))
        print(json.dumps(report))
    except BaseException:
        if entered:
            restore(before)
            (HOME/'source-rollback-complete').touch()
        raise

if __name__=='__main__':
    assert os.geteuid()==0 and socket.gethostname()=='svs-pi-server'
    os.umask(0o077)
    HOME.mkdir(mode=0o700,exist_ok=True)
    parser=argparse.ArgumentParser(); parser.add_argument('operation',choices=['snapshot','apply'])
    parser.add_argument('--retry-reviewed',action='store_true')
    args=parser.parse_args()
    snapshot() if args.operation=='snapshot' else apply(args.retry_reviewed)

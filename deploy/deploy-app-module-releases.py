"""Apply a hash-guarded source patch, preserving each active instance's variants."""
import argparse
import hashlib
import json
import os
import pwd
from pathlib import Path
import shutil
import socket
import subprocess
import tarfile


def run(args, data=None, cwd=None):
    r=subprocess.run(args,input=data,cwd=cwd,capture_output=True)
    if r.returncode:
        raise RuntimeError(str(args[0])+': '+r.stderr.decode(errors='replace')[-2000:]+r.stdout.decode(errors='replace')[-2000:])
    return r.stdout


def sha(path): return hashlib.sha256(path.read_bytes()).hexdigest() if path.is_file() else None


def main():
    parser=argparse.ArgumentParser(description=__doc__)
    parser.add_argument('environment',choices=['dev','stage','prod']);parser.add_argument('--apply',action='store_true')
    args=parser.parse_args();env=args.environment
    assert os.geteuid()==0
    assert socket.getfqdn()==('svs-pi-server' if env=='dev' else 'vps.clubunio.com')
    os.umask(0o077)
    base=Path('/var/www/svs-laravel/current').resolve() if env=='dev' else Path('/home/runcloud/webapps/ClubUnio'+env.capitalize())
    php='/usr/bin/php' if env=='dev' else '/RunCloud/Packages/php83rc/bin/php'
    user='www-data' if env=='dev' else 'clubunio-'+env
    def reload_runtime():
        run(['systemctl','reload','php8.3-fpm' if env=='dev' else 'php83rc-fpm'])
        push='clubunio-'+env+'-mobile-push.service'
        if subprocess.run(['systemctl','is-active','--quiet',push]).returncode==0:
            run(['systemctl','restart',push])
    home=Path('/root/clubunio-releases/app-module-releases-20261130')/env
    home.mkdir(parents=True,exist_ok=True,mode=0o700)
    payload=home/'payload'
    if not (home/'complete.json').exists():
        payload.mkdir(mode=0o700,exist_ok=True)
        bundle=Path('/tmp/app-module-releases-20261130.tar') if env=='dev' else Path('/root/app-module-releases-20261130.tar')
        with tarfile.open(bundle) as archive:
            assert all(m.isfile() and not m.name.startswith('/') and '..' not in Path(m.name).parts for m in archive.getmembers())
            archive.extractall(payload,filter='data')
    manifest=json.loads((payload/'manifest.json').read_text())
    assert all(sha(payload/p)==value for p,value in manifest['hashes'].items())
    candidate=home/'candidate';candidate.mkdir(exist_ok=True)
    paths=manifest['tracked']+manifest['new']
    originals={p:sha(base/p) for p in paths}
    for p in paths:
        assert not (base/p).is_symlink()
        assert p.startswith(('app/','config/','lang/','database/')) and '..' not in Path(p).parts
        dest=candidate/p;dest.parent.mkdir(parents=True,exist_ok=True)
        if p in manifest['tracked']:
            assert originals[p];shutil.copy2(base/p,dest)
        else:
            assert originals[p] is None,'Existing source preserved: '+p
            shutil.copy2(payload/'new'/p,dest)
    patch=['patch','--batch','--forward','--fuzz=0','-p1','-i',str(payload/'delta.patch')]
    run(patch+['--dry-run'],cwd=candidate)
    run(patch,cwd=candidate)
    for p in paths:run([php,'-l',str(candidate/p)])
    (home/'source-baseline.json').write_text(json.dumps(originals,indent=2))
    if not args.apply:
        print(json.dumps({'environment':env,'preflight':True,'files':len(paths)}));return
    assert not (home/'complete.json').exists()
    # Additive owner migration is performed separately on the VPS before activation.
    verify_db="""<?php $r=$argv[1];require $r.'/vendor/autoload.php';$a=require $r.'/bootstrap/app.php';$a->make(Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap();if(!Illuminate\\Support\\Facades\\DB::connection('clubunio')->getSchemaBuilder()->hasTable('clubunio.mobile_module_releases'))exit(2);"""
    run([php,'-r',verify_db.removeprefix('<?php '),str(base)])
    before=home/'before';before.mkdir(exist_ok=True)
    protected={p:sha(base/p) for p in ['composer.lock','config/auth.php','app/ClubUnio/Services/AccountSecurity.php']}
    acls={};ownership={};has_acl=shutil.which('getfacl') is not None and shutil.which('setfacl') is not None
    for p in paths+['bootstrap/cache/routes-v7.php']:
        if (base/p).is_file():
            dest=before/p;dest.parent.mkdir(parents=True,exist_ok=True);shutil.copy2(base/p,dest)
            stat=(base/p).stat();ownership[p]=(stat.st_uid,stat.st_gid,stat.st_mode & 0o777)
            acls[p]=run(['getfacl','-p',str(base/p)]).decode() if has_acl else ''
    key=Path('/root/clubunio-backups/master.key')
    if not key.exists():
        key=home.parent/'rollback.key'
        if not key.exists():key.write_bytes(os.urandom(48));key.chmod(0o600)
    def cipher(data,decrypt=False):return run(['openssl','enc','-aes-256-cbc','-pbkdf2','-iter','200000','-pass','file:'+str(key)]+(['-d'] if decrypt else ['-salt']),data=data)
    private=['.env','bootstrap/cache/config.php']
    for p in private:
        (home/(Path(p).name+'.enc')).write_bytes(cipher((base/p).read_bytes()))
    (home/'acls.json').write_text(json.dumps(acls,indent=2))
    applied=[]
    try:
        assert not (base/'storage/framework/down').exists()
        for p in paths:
            assert sha(base/p)==originals[p],'Concurrent source change: '+p
            dest=base/p
            missing=[];parent=dest.parent
            while not parent.exists():missing.append(parent);parent=parent.parent
            for directory in reversed(missing):
                directory.mkdir(mode=0o750)
                if has_acl:run(['setfacl','-m','u:'+user+':r-x',str(directory)])
                else:
                    os.chown(directory,0,pwd.getpwnam(user).pw_gid);directory.chmod(0o750)
            tmp=dest.with_suffix(dest.suffix+'.module-release-tmp')
            assert not tmp.exists();shutil.copy2(candidate/p,tmp)
            if p not in acls:
                tmp.chmod(0o640)
                if has_acl:run(['setfacl','-m','u:'+user+':r--',str(tmp)])
                else:os.chown(tmp,0,pwd.getpwnam(user).pw_gid)
            else:
                os.chown(tmp,*ownership[p][:2])
                if has_acl:run(['setfacl','--set-file=-',str(tmp)],data=acls[p].encode())
            os.replace(tmp,dest);applied.append(p)
        # Persist only this feature flag; preserve all unrelated private values.
        env_file=base/'.env';content=env_file.read_text()
        lines=content.splitlines();flag='CLUBUNIO_MOBILE_MODULE_RELEASES_ENABLED'
        assert sum(line.startswith(flag+'=') for line in lines)<=1
        lines=[flag+'=true' if line.startswith(flag+'=') else line for line in lines]
        if not any(line.startswith(flag+'=') for line in lines):lines.append(flag+'=true')
        env_file.write_text('\n'.join(lines)+'\n')
        config="""$p=$argv[1].'/bootstrap/cache/config.php';$c=require $p;if(($c['database']['connections']['clubunio']['database']??null)!==$argv[2])exit(3);$c['clubunio-mobile']['module_releases_enabled']=true;file_put_contents($p,'<?php return '.var_export($c,true).';');"""
        run([php,'-r',config,str(base),'clubunio_'+env])
        # Make newly registered backend routes available without changing authentication.
        run(['runuser','-u',user,'--',php,str(base/'artisan'),'route:cache'],cwd=base)
        run(['runuser','-u',user,'--',php,str(base/'artisan'),'view:cache'],cwd=base)
        check=(home.parent/'check.php').read_text().removeprefix('<?php')
        checks=run(['runuser','-u',user,'--',php,'-r',check,env,str(base)],cwd=base)
        result=json.loads(checks);assert result.get('passed') is True,result
        assert all(sha(base/p)==value for p,value in protected.items())
        reload_runtime()
        evidence={'environment':env,'passed':True,'checks':result,'files':len(paths),'protectedUnchanged':True}
        (home/'complete.json').write_text(json.dumps(evidence,indent=2));print(json.dumps(evidence))
    except BaseException:
        for p in reversed(applied):
            dest=base/p
            if originals[p]:
                shutil.copyfile(before/p,dest)
                os.chown(dest,*ownership[p][:2]);dest.chmod(ownership[p][2])
                if has_acl:
                    restore=home/'restore.acl';restore.write_text(acls[p]);run(['setfacl','--restore='+str(restore)])
            elif dest.is_file():dest.unlink()
        for p in private:(base/p).write_bytes(cipher((home/(Path(p).name+'.enc')).read_bytes(),True))
        routes=base/'bootstrap/cache/routes-v7.php'
        if (before/'bootstrap/cache/routes-v7.php').exists():shutil.copy2(before/'bootstrap/cache/routes-v7.php',routes)
        elif routes.exists():routes.unlink()
        reload_runtime()
        raise

if __name__=='__main__':main()

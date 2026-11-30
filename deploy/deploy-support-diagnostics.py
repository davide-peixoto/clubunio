"""Scoped, reversible support diagnostics deployment; no environment/DB/auth changes."""
import argparse,hashlib,json,os,pwd,shutil,socket,subprocess,tarfile
from pathlib import Path

def run(args,data=None,cwd=None):
    p=subprocess.run(args,input=data,cwd=cwd,capture_output=True)
    if p.returncode:raise RuntimeError(p.stderr.decode(errors='replace')[-1800:]+p.stdout.decode(errors='replace')[-1800:])
    return p.stdout

def sha(p):return hashlib.sha256(p.read_bytes()).hexdigest() if p.is_file() else None

def main():
    parser=argparse.ArgumentParser(description=__doc__);parser.add_argument('environment',choices=['dev','stage','prod']);parser.add_argument('--apply',action='store_true')
    args=parser.parse_args();env=args.environment
    assert os.geteuid()==0 and socket.getfqdn()==('svs-pi-server' if env=='dev' else 'vps.clubunio.com')
    os.umask(0o077)
    base=Path('/var/www/svs-laravel/current').resolve() if env=='dev' else Path('/home/runcloud/webapps/ClubUnio'+env.capitalize())
    php='/usr/bin/php' if env=='dev' else '/RunCloud/Packages/php83rc/bin/php';user='www-data' if env=='dev' else 'clubunio-'+env
    home=Path('/root/clubunio-releases/support-diagnostics-20261130')/env;home.mkdir(parents=True,exist_ok=True)
    assert not (home/'complete.json').exists()
    payload=home/'payload';payload.mkdir(exist_ok=True)
    bundle=Path('/tmp/support-diagnostics-20261130-prod.tar' if env=='prod' else '/tmp/support-diagnostics-20261130.tar')
    with tarfile.open(bundle) as archive:
        assert all(m.isfile() and not m.name.startswith('/') and '..' not in Path(m.name).parts for m in archive.getmembers())
        archive.extractall(payload,filter='data')
    manifest=json.loads((payload/'manifest.json').read_text());paths=manifest['tracked']+manifest['new']
    allowed=['app/ClubUnio/Http/SupportCenterController.php','app/ClubUnio/Mobile/MobileBootstrapState.php','app/ClubUnio/Services/SupportDiagnostics.php','app/ClubUnio/Services/MobileReleaseCatalog.php','config/clubunio-mobile-releases.php']
    assert sorted(paths)==sorted(allowed)
    assert all(sha(payload/p)==h for p,h in manifest['hashes'].items())
    candidate=home/'candidate';candidate.mkdir(exist_ok=True)
    originals={p:sha(base/p) for p in paths}
    for p in paths:
        dest=candidate/p;dest.parent.mkdir(parents=True,exist_ok=True)
        assert not (base/p).is_symlink()
        if p in manifest['tracked']:
            assert originals[p];dest.write_bytes((base/p).read_bytes().replace(b'\r\n',b'\n'))
        else:
            assert originals[p] is None;shutil.copy2(payload/'new'/p,dest)
    native_patch=home/'native.patch'
    native_patch.write_bytes((payload/'delta.patch').read_bytes().replace(b'clubora.',b'clubunio.'))
    patch=['patch','--batch','--forward','--fuzz=0','-p1','-i',str(native_patch)]
    run(patch+['--dry-run'],cwd=candidate);run(patch,cwd=candidate)
    for p in paths:run([php,'-l',str(candidate/p)])
    if not args.apply:print(json.dumps({'environment':env,'preflight':True,'files':len(paths)}));return
    assert not (base/'storage/framework/down').exists()
    before=home/'before';before.mkdir(exist_ok=True)
    protected={p:sha(base/p) for p in ['.env','bootstrap/cache/config.php','bootstrap/cache/routes-v7.php','config/auth.php','composer.lock','app/ClubUnio/Services/AccountSecurity.php']}
    acl=shutil.which('getfacl') and shutil.which('setfacl');acls={};owners={};applied=[]
    for p in paths:
        if originals[p]:
            target=before/p;target.parent.mkdir(parents=True,exist_ok=True);shutil.copy2(base/p,target)
            stat=(base/p).stat();owners[p]=(stat.st_uid,stat.st_gid,stat.st_mode & 0o777)
            if acl:acls[p]=run(['getfacl','-p',str(base/p)])
    def reload():run(['systemctl','reload','php8.3-fpm' if env=='dev' else 'php83rc-fpm'])
    try:
        for p in paths:
            assert sha(base/p)==originals[p],'Concurrent source change: '+p
            dest=base/p;assert dest.parent.is_dir()
            tmp=dest.with_suffix('.support-tmp');assert not tmp.exists();shutil.copy2(candidate/p,tmp)
            if p in owners:
                os.chown(tmp,*owners[p][:2]);tmp.chmod(owners[p][2])
                if acl:run(['setfacl','--set-file=-',str(tmp)],data=acls[p])
            else:
                tmp.chmod(0o640)
                if acl:run(['setfacl','-m','u:'+user+':r--',str(tmp)])
                else:os.chown(tmp,0,pwd.getpwnam(user).pw_gid)
            os.replace(tmp,dest);applied.append(p)
        assert all(sha(base/p)==h for p,h in protected.items())
        check=(payload/'check.php').read_text().removeprefix('<?php')
        result=json.loads(run(['runuser','-u',user,'--',php,'-r',check,str(base),'clubunio_'+env],cwd=base))
        assert result['passed'] is True
        reload()
        evidence={'environment':env,'passed':True,'files':len(paths),'protectedUnchanged':True,'checks':result}
        (home/'complete.json').write_text(json.dumps(evidence,indent=2));print(json.dumps(evidence))
    except BaseException:
        for p in reversed(applied):
            dest=base/p
            if originals[p]:
                shutil.copyfile(before/p,dest);os.chown(dest,*owners[p][:2]);dest.chmod(owners[p][2])
                if acl:run(['setfacl','--set-file=-',str(dest)],data=acls[p])
            else:dest.unlink()
        reload();raise
if __name__=='__main__':main()

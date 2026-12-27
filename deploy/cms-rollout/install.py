"""Backup-free application data rollout: CMS packages and opt-in endpoint only."""
import hashlib,json,os,shutil,socket,subprocess,sys,uuid
from pathlib import Path
home=Path(__file__).resolve().parent
app=Path('/home/runcloud/webapps/ClubUnioProd')
gate='/root/clubunio-svs-production/release-gate/prod-release-svs-gate.py'
php='/RunCloud/Packages/php83rc/bin/php'
user='clubunio-prod'
before=home/'before'
api='routes/api.php'
cfg='bootstrap/cache/config.php'
routes='bootstrap/cache/routes-v7.php'
expected={api:'803caba840f7a70df0b72ece1b5be41bd90e4261af189435d8b791428297afc0',
          cfg:'b70bc5ec974614ee5c5d485cb54dc7c068d1bc6ea844e4744a05dd7d02f4f3ad',
          routes:'954fc4e5acfb7bb8cb9fe31d502d79a188ddfb97f57f73c6cfdd2516cd37fc67'}


def require(ok,why):
    if not ok: raise RuntimeError(why)


def run(*args):
    p=subprocess.run(args,cwd=app,capture_output=True)
    if p.returncode:raise RuntimeError('Failed '+str(args[0])+' '+str(p.returncode))
    return p.stdout


def digest(f):
    return hashlib.sha256(f.read_bytes()).hexdigest()


def cli(*args):
    return run('runuser','-u',user,'--',php,*args)


def acl(path,public=False):
    perms='rx' if path.is_dir() else 'r'
    run('setfacl','-m','u:clubunio-prod:'+perms+',g:users-rc:---'+(',u:runcloud-www:'+perms if public else ''),str(path))


def deploy():
    require(socket.getfqdn()=='vps.clubunio.com' and os.geteuid()==0,'host')
    run('/usr/bin/python3',gate,'authorize','--ticket',os.environ['CLUBUNIO_SVS_RELEASE_TICKET'],
        '--command-json',json.dumps(['/usr/bin/python3']+sys.argv))
    os.umask(0o077)
    manifest=json.loads((home/'files.json').read_text())
    for item in list(expected)+list(manifest):
        dest=app/item
        require(dest.resolve()==dest and dest.is_relative_to(app),'path')
        if item in expected:
            require(digest(dest)==expected[item],item)
        else:
            require(not dest.exists(),item)
            if item.endswith('.php'):run(php,'-l',str(home/manifest[item]))
    before.mkdir(mode=0o700)
    for item in expected:
        dest=before/item
        dest.parent.mkdir(parents=True,exist_ok=True)
        shutil.copy2(app/item,dest)
    newdirs=[]
    installed=[]
    temps=[]
    def put(item,data):
        dest=app/item
        public=item.startswith('public/')
        for parent in reversed(dest.parents):
            if parent.is_relative_to(app) and not parent.exists():
                parent.mkdir()
                newdirs.append(parent)
                acl(parent,public)
        tmp=dest.with_name('.cu-'+uuid.uuid4().hex)
        temps.append(tmp)
        with tmp.open('xb') as stream:stream.write(data)
        if item in expected:
            require(digest(dest)==expected[item],'concurrent change')
            a=dest.stat()
            os.chown(tmp,a.st_uid,a.st_gid)
            shutil.copystat(dest,tmp)
            os.utime(tmp,None)
        else:
            require(not dest.exists(),'already installed')
            acl(tmp,public)
        tmp.replace(dest)
        installed.append(item)
    try:
        for item,name in manifest.items():
            if not item.startswith('public/'):put(item,(home/name).read_bytes())
        marker=b"require __DIR__.'/mobile.php';"
        orig=(before/api).read_bytes()
        require(orig.count(marker)==1,'route anchor')
        put(api,orig.replace(marker,marker+b"\nrequire __DIR__.'/clubunio-website-embeds.php';"))
        orig=(before/cfg).read_bytes().rstrip()
        require(orig.endswith(b');') and b'clubunio-website-embeds' not in orig,'config anchor')
        put(cfg,orig[:-2]+b"  'clubunio-website-embeds'=>array('enabled'=>true,'publications'=>array()),\n);")
        candidate=app/'bootstrap/cache'/('cms-'+uuid.uuid4().hex+'.php')
        temps.append(candidate)
        run('runuser','-u',user,'--','env','APP_ROUTES_CACHE='+str(candidate),php,'artisan','route:cache')
        require(candidate.is_file() and not candidate.is_symlink(),'cache not generated')
        compare="""function app($k){return new class{function setCompiledRoutes($r){$GLOBALS['r']=$r['attributes'];}};}
        function readRoutes($file){require $file;$out=[];foreach($GLOBALS['r'] as $name=>$v){
        if(str_starts_with($name,'generated::')){unset($v['action']['as']);}
        $out[]=json_encode([$v['methods'],$v['uri'],$v['action']['controller']??null,$v['action']['middleware']??[],preg_replace('/generated::[A-Za-z0-9]{16}$/D','generated::',$name)]);}
        sort($out);return $out;}
        $a=readRoutes($argv[1]);$b=readRoutes($argv[2]);
        if(count($b)!==count($a)+1 || array_diff($a,$b) || count(array_diff($b,$a))!==1 || !isset($GLOBALS['r']['clubunio.website.embed']))exit(9);
        echo count($b);"""
        count=cli('-r',compare,routes,str(candidate))
        put(routes,candidate.read_bytes())
        probe="""require 'vendor/autoload.php';$app=require 'bootstrap/app.php';
        $app->make(Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap();
        $route=app('router')->getRoutes()->getByName('clubunio.website.embed');
        if(!$route||!config('clubunio-website-embeds.enabled')||config('clubunio-website-embeds.publications')!==[])exit(21);
        $svc=app(App\\ClubUnio\\Services\\WebsiteEmbedData::class);
        try{app(App\\ClubUnio\\Http\\WebsiteEmbedController::class)(request(),$svc,str_repeat('0',32));exit(22);}
        catch(Symfony\\Component\\HttpKernel\\Exception\\HttpException $e){if($e->getStatusCode()!==404)exit(23);}
        foreach(['de','en'] as $locale){$t=trans('website_embed.fixtures',[],$locale);if($t==='website_embed.fixtures')exit(24);}
        echo 'pass';"""
        require(cli('-r',probe)==b'pass','runtime')
        for item,name in manifest.items():
            if item.startswith('public/'):put(item,(home/name).read_bytes())
        for item,name in manifest.items():require(digest(app/item)==digest(home/name),'deployed bytes')
        (home/'receipt.json').write_text(json.dumps(dict(routes=int(count),files={n:digest(app/n) for n in installed},publications=0)))
    except BaseException as exc:
        (home/'failure.txt').write_text(str(exc)[:140])
        for item in reversed(installed):
            dest=app/item
            if item in expected:
                tmp=dest.with_name('.restore-'+uuid.uuid4().hex)
                a=dest.stat()
                shutil.copy2(before/item,tmp)
                os.chown(tmp,a.st_uid,a.st_gid)
                tmp.replace(dest)
            else:dest.unlink()
        for d in reversed(newdirs):d.rmdir()
        raise
    finally:
        for tmp in temps:tmp.unlink(missing_ok=True)


if __name__=='__main__': deploy()

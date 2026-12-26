"""Install the tenant gateway and session revision via the sealed production gate."""
import hashlib,json,os,shutil,socket,subprocess,sys,uuid
from pathlib import Path
home=Path(__file__).resolve().parent
app=Path('/home/runcloud/webapps/ClubUnioProd')
gate='/root/clubunio-svs-production/release-gate/prod-release-svs-gate.py'
php='/RunCloud/Packages/php83rc/bin/php'
user='clubunio-prod'
before=home/'before'
api='routes/api.php'
web='routes/web.php'
routes='bootstrap/cache/routes-v7.php'
expected={web:'94a891872ac0e837577f4572867b57082e80ef0884b75f23c0f9f64960ca6499',
          api:'6ec24041db13308d5d582b10c7a3e37b1162367dd23ee0055d2afc862ced91d7',
          routes:'81185358c8c1594c28e4429aabee197f746c6a3ba142f501b896b29d65341c54'}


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
        for item,anchor in [(api,'clubunio-website-embeds'),(web,'clubunio-platform')]:
            marker=("require __DIR__.'/"+anchor+".php';").encode()
            orig=(before/item).read_bytes()
            require(orig.count(marker)==1,'route anchor')
            put(item,orig.replace(marker,marker+("\nrequire __DIR__.'/erp-club-"+item.split('/')[1]+"';").encode()))
        candidate=app/'bootstrap/cache'/('erp-'+uuid.uuid4().hex+'.php')
        temps.append(candidate)
        run('runuser','-u',user,'--','env','APP_ROUTES_CACHE='+str(candidate),php,'artisan','route:cache')
        require(candidate.is_file() and not candidate.is_symlink(),'cache not generated')
        compare="""function app($k){return new class{function setCompiledRoutes($r){$GLOBALS['r']=$r['attributes'];}};}
        function readRoutes($file){require $file;$out=[];foreach($GLOBALS['r'] as $name=>$v){
        if(str_starts_with($name,'generated::')){unset($v['action']['as']);}
        $out[]=json_encode([$v['methods'],$v['uri'],$v['action']['controller']??null,$v['action']['middleware']??[],preg_replace('/generated::[A-Za-z0-9]{16}$/D','generated::',$name)]);}
        sort($out);return $out;}
        $a=readRoutes($argv[1]);$b=readRoutes($argv[2]);
        if(count($b)!==count($a)+4 || array_diff($a,$b) || count(array_diff($b,$a))!==4 || !isset($GLOBALS['r']['clubunio.erp.open']))exit(9);
        echo count($b);"""
        count=cli('-r',compare,routes,str(candidate))
        put(routes,candidate.read_bytes())
        probe="""require 'vendor/autoload.php';$app=require 'bootstrap/app.php';
        $app->make(Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap();
        foreach(['open','assign','license','authorize'] as $n){
            $route=app('router')->getRoutes()->getByName('clubunio.erp.'.$n);
            if(!$route || !is_callable([$route->getController(),$route->getActionMethod()]))exit(21);
        }
        $request=Illuminate\\Http\\Request::create('https://app.clubunio.com/api/clubunio/erp-sites/0/authorize','POST');
        try{app(App\\ClubUnio\\Http\\ErpClubGateway::class)->authorizeSite($request,'0');exit(22);}
        catch(Symfony\\Component\\HttpKernel\\Exception\\HttpException $e){if($e->getStatusCode()!==403)exit(23);}
        echo 'pass';"""
        require(cli('-r',probe)==b'pass','runtime')
        for item,name in manifest.items():require(digest(app/item)==digest(home/name),'deployed bytes')
        receipt=json.dumps(dict(routes=int(count),files={n:digest(app/n) for n in installed}))
        ddl=(home/'session.sql').read_text().rstrip()
        require(ddl.endswith('COMMIT;'),'boundary')
        sql=ddl[:-7]+(home/'session-acl.sql').read_text()+'\nCOMMIT;\n'
        subprocess.run(['runuser','-u','postgres','--','psql','-Xq','-v','ON_ERROR_STOP=1','-d','clubunio_prod'],
                       input=sql.encode(),check=True)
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
    else:
        (home/'receipt.json').write_text(receipt)
    finally:
        for tmp in temps:tmp.unlink(missing_ok=True)


if __name__=='__main__': deploy()

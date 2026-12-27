"""Install master-template management via the sealed production gate."""
import hashlib,json,os,shutil,socket,subprocess,sys,uuid
from pathlib import Path
home=Path(__file__).resolve().parent
stage=sys.argv[1:]==['--stage']
app=Path('/home/runcloud/webapps/ClubUnioStage' if stage else '/home/runcloud/webapps/ClubUnioProd')
gate='/root/clubunio-svs-production/release-gate/prod-release-svs-gate.py'
php='/RunCloud/Packages/php83rc/bin/php'
user='clubunio-stage' if stage else 'clubunio-prod'
before=home/('before-stage' if stage else 'before-prod')
web='routes/clubunio-platform.php'
view='resources/views/clubunio/platform/show.blade.php'
routes='bootstrap/cache/routes-v7.php'
expected={web:'e6d60c747fd4d8ff71e1452ebca521ff046413370ded2f9af832d94b44c46b89',
 view:'f5692babb85d2e7f5bace789ddbc5e6f46afb5ad0d05ee7c9f8f7230c79b7c33' if stage else '2038b96cad18d3616b0cf6d252e963d26c6d06b040a30ed2dc8a57d6edb1686e',
 routes:'ff10f87d3c928cbcc09de2b5b0b7326c79af3f44903adae1fc194f41130cb908' if stage else 'a817c20ea5fab15d39113f5880c3347259fc45107826f04f8c8cae9f572a4af0'}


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
    run('setfacl','-m','u:'+user+':'+perms+',g:users-rc:---'+(',u:runcloud-www:'+perms if public else ''),str(path))


def deploy():
    require(socket.getfqdn()=='vps.clubunio.com' and os.geteuid()==0,'host')
    if not stage: run('/usr/bin/python3',gate,'authorize','--ticket',os.environ['CLUBUNIO_SVS_RELEASE_TICKET'],
        '--command-json',json.dumps(['/usr/bin/python3']+sys.argv))
    os.umask(0o077)
    manifest={'app/ClubUnio/Http/ErpMasterController.php':'ErpMasterController.php',
        'resources/views/clubunio/platform/erp-master.blade.php':'master.blade.php',
        'routes/erp-master.php':'master-routes.php','lang/de/erp_master.php':'de.php','lang/en/erp_master.php':'en.php'}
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
        old=(before/web).read_bytes()
        put(web,old+b"\nrequire __DIR__.'/erp-master.php';\n")
        old=(before/view).read_bytes()
        marker=b"@include('clubunio.platform.monitoring')"
        require(old.count(marker)==1,'view anchor')
        addition=b"""<p><a href="{{ route('clubunio.platform.erp-master',$tenant->id) }}">{{ __('erp_master.title') }}</a></p>"""
        put(view,old.replace(marker,marker+b'\n'+addition))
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
        if(count($b)!==count($a)+1 || array_diff($a,$b) || count(array_diff($b,$a))!==1 || !isset($GLOBALS['r']['clubunio.platform.erp-master']))exit(9);
        echo count($b);"""
        count=cli('-r',compare,routes,str(candidate))
        put(routes,candidate.read_bytes())
        probe="""require 'vendor/autoload.php';$app=require 'bootstrap/app.php';
        $app->make(Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap();
        $route=app('router')->getRoutes()->getByName('clubunio.platform.erp-master');
        if(!$route||!is_callable($route->getController()))exit(21);
        foreach(['de','en'] as $l){
            if(trans('erp_master.title',[],$l)==='erp_master.title')exit(22);
        }
        foreach(['clubunio.platform.erp-master','clubunio.platform.show'] as $v){
            $src=file_get_contents(view()->getFinder()->find($v));
            token_get_all(app('blade.compiler')->compileString($src),TOKEN_PARSE);
        }
        echo 'pass';"""
        require(cli('-r',probe)==b'pass','runtime')
        for item,name in manifest.items():require(digest(app/item)==digest(home/name),'deployed bytes')
        receipt=json.dumps(dict(routes=int(count),files={n:digest(app/n) for n in installed}))
        ddl=(home/'master.sql').read_text().rstrip()
        require(ddl.endswith('COMMIT;'),'boundary')
        sql=ddl[:-7]+(home/'master-acl.sql').read_text()+'\nCOMMIT;\n'
        db='clubunio_prod'
        if stage:
            db='clubunio_stage'
            base=home.parent
            parts=[(base/f).read_text().strip().removeprefix('BEGIN;').removesuffix('COMMIT;')
                   for f in ['live.sql','acl.sql','session.sql','session-acl.sql']]
            sql=('BEGIN;\n'+'\n'.join(parts)+'\n'+sql.removeprefix('BEGIN;')).replace('clubunio_prod','clubunio_stage')
        subprocess.run(['runuser','-u','postgres','--','psql','-Xq','-v','ON_ERROR_STOP=1','-d',db],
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
        (before/'receipt.json').write_text(receipt)
    finally:
        for tmp in temps:tmp.unlink(missing_ok=True)


if __name__=='__main__': deploy()

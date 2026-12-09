"""Scoped follow-up to app module releases. Run as root; preserve native variants and ACL."""
import hashlib,json,os,pwd,shutil,socket,subprocess,sys,tarfile
from pathlib import Path

def run(args,data=None,cwd=None):
    r=subprocess.run(args,input=data,capture_output=True,cwd=cwd)
    if r.returncode:raise RuntimeError(r.stderr.decode(errors='replace')[-1600:]+r.stdout.decode(errors='replace')[-1600:])
    return r.stdout

def main():
    env=sys.argv[1];assert env in ['dev','stage','prod'] and os.geteuid()==0
    db_mode='--database' in sys.argv
    assert socket.getfqdn()==('vps.clubunio.com' if db_mode or env!='dev' else 'svs-pi-server')
    os.umask(0o077)
    home=Path('/root/clubunio-releases/sport-sections-20261130')/env/('db' if db_mode else 'source');home.mkdir(parents=True,exist_ok=True)
    assert not (home/'complete.json').exists()
    bundle=Path('/tmp/sport-sections-20261130.tar' if env=='dev' and not db_mode else '/root/sport-sections-20261130.tar')
    with tarfile.open(bundle) as a:
        assert all(m.isfile() and '/' not in m.name for m in a.getmembers())
        a.extractall(home,filter='data')
    if db_mode:
        db='clubunio_'+env
        plain=run(['runuser','-u','postgres','--','pg_dump','-Fc','-d',db])
        cipher=['openssl','enc','-aes-256-cbc','-pbkdf2','-iter','200000','-pass','file:/root/clubunio-backups/master.key']
        saved=home/'database.dump.enc';saved.write_bytes(run(cipher+['-salt'],plain))
        recovered=run(cipher+['-d'],saved.read_bytes());assert recovered==plain
        assert b'TOC Entries' in run(['pg_restore','--list'],recovered)
        run(['runuser','-u','postgres','--','psql','-X','-v','ON_ERROR_STOP=1','-d',db],(home/(env+'.sql')).read_bytes())
    else:
        base=Path('/var/www/svs-laravel/current').resolve() if env=='dev' else Path('/home/runcloud/webapps/ClubUnio'+env.capitalize())
        user='www-data' if env=='dev' else 'clubunio-'+env
        php='/usr/bin/php' if env=='dev' else '/RunCloud/Packages/php83rc/bin/php'
        spec=json.loads((home/'paths.json').read_text());paths=spec['tracked'];new=spec['migration']
        candidate=home/'candidate';original=home/'before';acls={};stats={};hashes={}
        acl=shutil.which('getfacl') is not None
        for name in paths:
            src=base/name;assert src.is_file() and not src.is_symlink()
            for folder in [candidate,original]:
                dest=folder/name;dest.parent.mkdir(parents=True,exist_ok=True);shutil.copy2(src,dest)
            st=src.stat();stats[name]=(st.st_uid,st.st_gid,st.st_mode & 0o777)
            hashes[name]=hashlib.sha256(src.read_bytes()).hexdigest()
            if acl:acls[name]=run(['getfacl','-p',str(src)])
        assert not (base/new).exists()
        run(['patch','--batch','--forward','--fuzz=0','-p1','-i',str(home/'delta.patch')],cwd=candidate)
        for name in paths:run([php,'-l',str(candidate/name)])
        run([php,'-l',str(home/'migration.php')])
        written=[]
        try:
            for name in paths+[new]:
                dest=base/name;tmp=dest.with_suffix('.sport-tmp');assert not tmp.exists()
                if name in paths:assert hashlib.sha256(dest.read_bytes()).hexdigest()==hashes[name]
                shutil.copy2(candidate/name if name in paths else home/'migration.php',tmp)
                if name in stats:
                    os.chown(tmp,*stats[name][:2]);tmp.chmod(stats[name][2])
                    if acl:run(['setfacl','--set-file=-',str(tmp)],acls[name])
                else:
                    os.chown(tmp,0,pwd.getpwnam(user).pw_gid);tmp.chmod(0o640)
                    if acl:run(['setfacl','-m','u:'+user+':r--',str(tmp)])
                os.replace(tmp,dest);written.append(name)
            check="""require $argv[1].'/vendor/autoload.php';$a=require $argv[1].'/bootstrap/app.php';$a->make(Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap();$s=app(App\\ClubUnio\\Services\\MobileModuleReleases::class);if(!$s->enabled()||!$s->ready()||count(array_intersect(['Anlagenstatus','Platzreservationen','ChatUebersetzung'],array_keys($s::MODULES)))!==3)exit(2);$t=App\\ClubUnio\\Models\\Tenant::where('slug','sv-sissach')->sole();$db=Illuminate\\Support\\Facades\\DB::connection('clubunio');if($db->table('clubunio.mobile_module_releases')->where('tenant_id',$t->id)->whereIn('module_key',['Anlagenstatus','Platzreservationen','ChatUebersetzung'])->count()!==3)exit(3);foreach(['de','en'] as $lang){app()->setLocale($lang);if(trans('app-modules.sports_facility')==='app-modules.sports_facility')exit(4);}echo 'Native section registry and policies verified';"""
            result=run(['runuser','-u',user,'--',php,'-r',check,str(base)]).decode()
            run(['systemctl','reload','php8.3-fpm' if env=='dev' else 'php83rc-fpm'])
            push='clubunio-'+env+'-mobile-push.service'
            if subprocess.run(['systemctl','is-active','--quiet',push]).returncode==0:run(['systemctl','restart',push])
        except BaseException:
            for name in written:
                dest=base/name
                if name==new:dest.unlink()
                else:
                    shutil.copyfile(original/name,dest);os.chown(dest,*stats[name][:2]);dest.chmod(stats[name][2])
                    if acl:run(['setfacl','--set-file=-',str(dest)],acls[name])
            run(['systemctl','reload','php8.3-fpm' if env=='dev' else 'php83rc-fpm']);raise
    evidence={'environment':env,'database':db_mode,'passed':True,'bundleSha256':hashlib.sha256(bundle.read_bytes()).hexdigest()}
    (home/'complete.json').write_text(json.dumps(evidence));print(json.dumps(evidence))

if __name__=='__main__':main()

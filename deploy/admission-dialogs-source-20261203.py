"""Small source-only correction, exact before hashes, native QA, ACL-preserving rollback."""
import hashlib,json,os,pwd,shutil,socket,subprocess,sys,time,base64
from pathlib import Path

def main():
    assert os.geteuid()==0 and len(sys.argv)==4
    env,payload_name,pin=sys.argv[1:];assert env in ['dev','stage','prod']
    dev=env=='dev';root=Path('/var/www/svs-laravel/current').resolve()if dev else Path('/home/runcloud/webapps/ClubUnio'+env.capitalize())
    assert root.is_dir() and (socket.getfqdn()=='vps.clubunio.com'if not dev else str(root).startswith('/var/www/svs-laravel/releases/'))
    if env=='prod':
        ticket=os.environ.get('CLUBUNIO_SVS_RELEASE_TICKET');assert ticket,'Tested release wrapper ticket required'
        subprocess.run(['/usr/bin/python3','/root/clubunio-svs-production/release-gate/prod-release-svs-gate.py','authorize','--ticket',ticket,'--command-json',json.dumps(['/usr/bin/python3',str(Path(__file__).resolve()),*sys.argv[1:]])],check=True,capture_output=True)
    user='www-data'if dev else'clubunio-'+env;php='/usr/bin/php'if dev else'/RunCloud/Packages/php83rc/bin/php'
    payload=Path(payload_name);assert hashlib.sha256(payload.read_bytes()).hexdigest()==pin
    m=json.loads(payload.read_text());assert m['target']==env
    files={n:base64.b64decode(v)for n,v in m['files'].items()}
    assert set(files)=={'app/ClubUnio/Resources/RegistrationProcessActions.php','app/ClubUnio/Resources/AdmissionContributionActions.php','app/ClubUnio/Resources/RegistrationResource/Pages/ListRegistrations.php','public/css/clubunio-workflows.css'} and set(files)==set(m['before'])
    assert set(m['qa_hashes'])=={'tools/admission-release-native-qa.php','tools/account-privacy-native-qa.php','tools/postgres-regressions-native-qa.php'}
    os.umask(0o077);home=Path('/root/clubunio-releases/admission-dialogs-source-'+env+'-'+str(time.time_ns()));home.mkdir(mode=0o700)
    def digest(p):return hashlib.sha256(p.read_bytes()).hexdigest()if p.is_file()else None
    def run(args,actor=False):
        r=subprocess.run((['runuser','-u',user,'--']if actor else[])+args,cwd=root,capture_output=True)
        if r.returncode:(home/'private-error.log').write_bytes(r.stdout+r.stderr);raise RuntimeError('Native source validation failed; private diagnostic retained')
        return r.stdout
    protected={n:digest(root/n)for n in ['.env','.env.postgresql.local','bootstrap/cache/config.php','composer.lock']}
    assert all(digest(root/n)==h for n,h in m['qa_hashes'].items()),'Native QA changed'
    before=home/'before';metadata={};installed=[]
    for n,b in files.items():
        dest=root/n;assert not dest.is_symlink()and digest(dest)==m['before'][n],'Concurrent source change'
        if dest.exists():
            st=dest.stat();metadata[n]=(st.st_uid,st.st_gid,st.st_mode&0o7777);copy=before/n;copy.parent.mkdir(parents=True,exist_ok=True);shutil.copy2(dest,copy)
        else:metadata[n]=None
        lint=home/('lint-'+str(len(metadata))+'.php');lint.write_bytes(b);run([php,'-l',str(lint)])
    try:
        for n,b in files.items():
            dest=root/n;temp=dest.with_name('.'+dest.name+'.billing-draft-next');assert not temp.exists()
            if dest.exists():shutil.copy2(dest,temp);os.chown(temp,*metadata[n][:2])
            temp.write_bytes(b)
            if metadata[n]is None:
                temp.chmod(0o640)
                if dev:os.chown(temp,0,pwd.getpwnam(user).pw_gid)
                else:run(['setfacl','-m','u:'+user+':r--,g:users-rc:---',str(temp)])
            os.replace(temp,dest);installed.append(n)
        run([php,'artisan','route:cache'],True);run([php,'artisan','view:cache'],True)
        routes=json.loads(run([php,'artisan','route:list','--path=account-deletion','--json'],True))
        assert any(r.get('uri')=='account-deletion/{locale?}' and 'GET' in r.get('method','') for r in routes),'Public privacy route missing'
        admission=json.loads(run([php,'tools/admission-release-native-qa.php',str(root),env],True));assert not admission['failed'] and admission['rollback'] and admission['outbound']==0
        privacy=json.loads(run([php,'tools/account-privacy-native-qa.php',str(root),env],True));assert not privacy['failed'] and privacy['rollback'] and privacy['outbound']==0
        regressions=json.loads(run([php,'tools/postgres-regressions-native-qa.php',str(root),env],True));assert not regressions['failed'] and regressions['rollback'] and regressions['outbound']==0
        qa={'admission':{'checks':len(admission['checks']),'failed':admission['failed'],'rollback':admission['rollback']},'privacy':privacy,'regressions':regressions}
        assert all(digest(root/n)==h for n,h in protected.items()),'Protected configuration changed'
        assert all(digest(root/n)==hashlib.sha256(b).hexdigest()for n,b in files.items())
        run(['systemctl','reload','php8.3-fpm'if dev else'php83rc-fpm'])
        result={'target':env,'files':len(files),'source_commit':m['source_commit'],'backup':str(home),'qa':qa,'protected_configuration_preserved':True,'data_migration':False}
        (home/'complete.json').write_text(json.dumps(result,indent=2));print(json.dumps(result))
    except BaseException:
        for n in reversed(installed):
            dest=root/n;assert digest(dest)==hashlib.sha256(files[n]).hexdigest(),'Concurrent rollback change'
            if metadata[n]is None:dest.unlink()
            else:shutil.copy2(before/n,dest);os.chown(dest,*metadata[n][:2]);os.chmod(dest,metadata[n][2])
        run([php,'artisan','route:cache'],True);run([php,'artisan','view:cache'],True)
        run(['systemctl','reload','php8.3-fpm'if dev else'php83rc-fpm'])
        raise

if __name__=='__main__':main()

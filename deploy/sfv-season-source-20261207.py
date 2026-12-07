"""Small source-only correction, exact before hashes, native QA, ACL-preserving rollback."""
import hashlib,json,os,pwd,shutil,socket,subprocess,sys,time,base64,datetime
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
    assert set(files)=={'app/ClubUnio/Services/AutomaticTeamPlanningSources.php','app/ClubUnio/Services/AutomaticTeamPlanningService.php','app/ClubUnio/Mobile/MobilePlanningFederationData.php','tools/sfv-season-native-qa.php'} and set(files)==set(m['before'])
    os.umask(0o077);home=Path('/root/clubunio-releases/sfv-season-20261207-'+env+'-'+str(time.time_ns()));home.mkdir(mode=0o700)
    def digest(p):return hashlib.sha256(p.read_bytes()).hexdigest()if p.is_file()else None
    def run(args,actor=False,input_bytes=None):
        r=subprocess.run((['runuser','-u',user,'--']if actor else[])+args,cwd=root,capture_output=True,input=input_bytes)
        if actor and len(args)>1 and args[1]=='tools/sfv-season-native-qa.php':
            (home/'qa-private.log').write_bytes(r.stdout+r.stderr)
        if r.returncode:(home/'private-error.log').write_bytes(r.stdout+r.stderr);raise RuntimeError('Native source validation failed; private diagnostic retained')
        return r.stdout
    protected=m['protected_before']
    assert all(digest(root/n)==h for n,h in protected.items()),'Concurrent protected configuration change'
    if env=='prod':
        proof=Path(m['copy_proof']['path']);assert digest(proof)==m['copy_proof']['sha256']
        q=json.loads(proof.read_text());assert q['source_commit']==m['source_commit'] and q['files']=={n:hashlib.sha256(b).hexdigest()for n,b in files.items()}
        assert q['qa']['failed']==0 and q['qa']['rollback'] and q['qa']['copy'] and q['copy_removed']
        assert 0 <= time.time()-q['completed_epoch'] <= 10800,'Fresh native copy rehearsal required'
    before=home/'before';metadata={};installed=[]
    for n,b in files.items():
        dest=root/n;assert not dest.is_symlink()and digest(dest)==m['before'][n],'Concurrent source change'
        if dest.exists():
            st=dest.stat();metadata[n]=(st.st_uid,st.st_gid,st.st_mode&0o7777);copy=before/n;copy.parent.mkdir(parents=True,exist_ok=True);shutil.copy2(dest,copy)
        else:metadata[n]=None
        lint=home/('lint-'+str(len(metadata))+'.php');lint.write_bytes(b);run([php,'-l',str(lint)])
    try:
        order=['app/ClubUnio/Services/AutomaticTeamPlanningSources.php','app/ClubUnio/Services/AutomaticTeamPlanningService.php','app/ClubUnio/Mobile/MobilePlanningFederationData.php','tools/sfv-season-native-qa.php']
        for n in order:
            b=files[n]
            dest=root/n;temp=dest.with_name('.'+dest.name+'.sfv-season-20261207-next');assert not temp.exists()
            if dest.exists():shutil.copy2(dest,temp);os.chown(temp,*metadata[n][:2])
            temp.write_bytes(b)
            if metadata[n]is None:
                temp.chmod(0o640)
                if dev:os.chown(temp,0,pwd.getpwnam(user).pw_gid)
                else:run(['setfacl','-m','u:'+user+':r--,g:users-rc:---',str(temp)])
            if metadata[n] is not None and 'system.posix_acl_access' in os.listxattr(dest):
                assert os.getxattr(dest,'system.posix_acl_access')==os.getxattr(temp,'system.posix_acl_access')
            os.replace(temp,dest);installed.append(n)
            run(['test','-r',str(dest)],True)
        qa=json.loads(run([php,'tools/sfv-season-native-qa.php',str(root),env],True));assert not qa['failed'] and qa['rollback'] and qa['provider_calls']==0 and qa['outbound_delivery']==0 and len(qa['checks'])>=18
        assert all(digest(root/n)==h for n,h in protected.items()),'Protected configuration changed'
        assert all(digest(root/n)==hashlib.sha256(b).hexdigest()for n,b in files.items())
        run(['systemctl','reload','php8.3-fpm'if dev else'php83rc-fpm'])
        url={'dev':'https://dev.clubunio.ch','stage':'https://stage.clubunio.com','prod':'https://app.clubunio.com'}[env]
        run(['curl','--fail','--silent','--max-time','30','--output','/dev/null',url+'/up'])
        result={'health':200,'hashes':{n:digest(root/n)for n in files},'target':env,'files':len(files),'source_commit':m['source_commit'],'backup':str(home),'qa':qa,'protected_configuration_preserved':True,'data_migration':False}
        (home/'complete.json').write_text(json.dumps(result,indent=2));print(json.dumps(result))
    except BaseException:
        for n in reversed(installed):
            dest=root/n;assert digest(dest)==hashlib.sha256(files[n]).hexdigest(),'Concurrent rollback change'
            if metadata[n]is None:dest.unlink()
            else:shutil.copy2(before/n,dest);os.chown(dest,*metadata[n][:2]);os.chmod(dest,metadata[n][2])
        run(['systemctl','reload','php8.3-fpm'if dev else'php83rc-fpm'])
        raise

if __name__=='__main__':main()

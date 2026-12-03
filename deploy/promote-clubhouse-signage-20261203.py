"""Pinned Stage/PROD file-only promotion. PROD requires the tested gate ticket."""
import base64,hashlib,json,os,pathlib,pwd,shutil,socket,subprocess,sys,time
def main():
    assert os.geteuid()==0 and len(sys.argv)==4 and socket.getfqdn()=='vps.clubunio.com'
    env,payload,pin=sys.argv[1:];assert env in ['stage','prod']
    if env=='prod':
        ticket=os.environ.get('CLUBUNIO_SVS_RELEASE_TICKET');assert ticket,'PROD release gate ticket required'
        subprocess.run(['/usr/bin/python3','/root/clubunio-svs-production/release-gate/prod-release-svs-gate.py','authorize','--ticket',ticket,'--command-json',json.dumps(['/usr/bin/python3',str(pathlib.Path(__file__).resolve()),*sys.argv[1:]])],check=True,capture_output=True)
    raw=pathlib.Path(payload).read_bytes();assert hashlib.sha256(raw).hexdigest()==pin
    m=json.loads(raw);assert m['target']==env
    files={n:base64.b64decode(b) for n,b in m['files'].items()};assert set(files)==set(m['before']) and (len(files)==13 if m.get('feature')=='menu-images' else 15<=len(files)<=18)
    assert not any('demo' in n.lower() for n in files) if env=='prod' else True
    root=pathlib.Path('/home/runcloud/webapps/ClubUnio'+env.capitalize());user='clubunio-'+env;php='/RunCloud/Packages/php83rc/bin/php'
    os.umask(0o077);home=pathlib.Path('/root/clubunio-releases/clubhouse-signage-'+env+'-'+str(time.time_ns()));home.mkdir(mode=0o700)
    def digest(p):return hashlib.sha256(p.read_bytes()).hexdigest() if p.is_file() else None
    def run(args,actor=False):
        r=subprocess.run((['runuser','-u',user,'--'] if actor else [])+args,cwd=root,capture_output=True)
        if r.returncode:(home/'errors-private.log').write_bytes(r.stdout+r.stderr);raise RuntimeError('Native signage validation failed; private diagnostic retained')
        return r.stdout
    assert all(digest(root/n)==h for n,h in m['protected'].items()),'Configuration baseline changed'
    metadata={};installed=[]
    for n,b in files.items():
        p=pathlib.Path(n);assert not p.is_absolute() and '..' not in p.parts and p.parts[0] in ['app','resources','public','lang','routes','tools']
        dest=root/n;assert not dest.is_symlink() and dest.resolve().is_relative_to(root) and digest(dest)==m['before'][n],'Concurrent source change: '+n
        if dest.exists():
            st=dest.stat();metadata[n]=(st.st_uid,st.st_gid,st.st_mode&0o7777)
            saved=home/'before'/n;saved.parent.mkdir(parents=True,exist_ok=True);shutil.copy2(dest,saved)
        else:metadata[n]=None
        if n.endswith('.php'):
            lint=home/('lint-'+str(len(metadata))+'.php');lint.write_bytes(b);run([php,'-l',str(lint)])
    try:
        for n,b in files.items():
            dest=root/n
            if not dest.parent.exists():
                assert n.startswith('public/images/');dest.parent.mkdir(parents=True,mode=0o755);dest.parent.chmod(0o755)
            temp=dest.with_name('.'+dest.name+'.signage-next');assert not temp.exists()
            if metadata[n]:shutil.copy2(dest,temp);os.chown(temp,*metadata[n][:2])
            temp.write_bytes(b)
            if metadata[n] is None:
                temp.chmod(0o644 if n.startswith('public/') else 0o640)
                run(['setfacl','-m','u:'+user+':r--,g:users-rc:---',str(temp)])
            os.replace(temp,dest);installed.append(n)
        run([php,'artisan','route:cache'],True)
        run([php,'artisan','view:cache'],True)
        raw_qa=run([php,'tools/clubhouse-signage-promotion-qa.php',env],True)
        (home/'qa-output-private.log').write_bytes(raw_qa)
        qa=json.loads(raw_qa);assert qa['rollback'] and qa['menus_unchanged'] and qa['settings_unchanged']
        if m.get('feature')=='menu-images':
            raw_images=run([php,'tools/clubhouse-menu-image-promotion-qa.php',env],True)
            (home/'image-qa-output-private.log').write_bytes(raw_images)
            image_qa=json.loads(raw_images);assert image_qa['rollback'] and image_qa['paid_calls']==0
        assert all(digest(root/n)==h for n,h in m['protected'].items())
        assert all(digest(root/n)==hashlib.sha256(b).hexdigest() for n,b in files.items())
        run(['systemctl','reload','php83rc-fpm'])
        result={'target':env,'files':len(files),'source_commit':m['source_commit'],'backup':str(home),'qa':qa,'image_qa':image_qa if m.get('feature')=='menu-images' else None,'data_migration':False,'configuration_unchanged':True}
        (home/'complete.json').write_text(json.dumps(result,indent=2));print(json.dumps(result))
    except BaseException:
        for n in reversed(installed):
            dest=root/n;assert digest(dest)==hashlib.sha256(files[n]).hexdigest(),'Concurrent rollback source'
            if metadata[n] is None:dest.unlink()
            else:shutil.copy2(home/'before'/n,dest);os.chown(dest,*metadata[n][:2]);os.chmod(dest,metadata[n][2])
        run([php,'artisan','route:cache'],True);run([php,'artisan','view:cache'],True);run(['systemctl','reload','php83rc-fpm']);raise
if __name__=='__main__':main()

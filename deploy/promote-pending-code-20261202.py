"""Sealed Stage/PROD source promotion. Additive DB migration is a separate verified owner phase."""
import base64,hashlib,json,os,pwd,shutil,socket,subprocess,sys,tarfile,time
from pathlib import Path

PHP='/RunCloud/Packages/php83rc/bin/php'
def main():
    assert os.geteuid()==0 and socket.getfqdn()=='vps.clubunio.com'
    assert len(sys.argv)==3 and sys.argv[1] in ['stage','prod']
    env=sys.argv[1];pin=sys.argv[2];user='clubunio-'+env
    if env=='prod':
        ticket=os.environ.get('CLUBUNIO_SVS_RELEASE_TICKET')
        if not ticket: raise RuntimeError('PROD requires the tested SVS release wrapper; see deploy/CLUBUNIO-PROD-RELEASE-GATE.md')
        subprocess.run(['/usr/bin/python3','/root/clubunio-svs-production/release-gate/prod-release-svs-gate.py','authorize','--ticket',ticket,'--command-json',json.dumps(['/usr/bin/python3',*sys.argv])],check=True)
    root=Path('/home/runcloud/webapps/ClubUnio'+env.capitalize());home=Path('/root/clubunio-releases/pending-'+env+'-20261202')
    payload=home/'payload.tar.gz';assert hashlib.sha256(payload.read_bytes()).hexdigest()==pin
    m=json.loads((home/'manifest.json').read_text());assert m['target']==env and m['root']==str(root)
    files=m['files'];assert 10<=len(files)<=700 and set(files)==set(m['baseline'])
    assert json.loads((home/'applied.json').read_text())['applied']
    os.umask(0o077);backup=home/('code-'+str(time.time_ns()));backup.mkdir(mode=0o700)
    def run(args,as_user=False):
        if as_user:args=['runuser','-u',user,'--']+args
        r=subprocess.run(args,cwd=root,capture_output=True)
        if r.returncode:
            with (backup/'private-errors.log').open('ab')as log:log.write(r.stdout+r.stderr+b'\n')
            raise RuntimeError('Promotion command failed: '+Path(args[0]).name)
        return r.stdout
    def digest(p):return hashlib.sha256(p.read_bytes().replace(b'\r\n',b'\n')).hexdigest()if p.is_file()else None
    for name,sha in m['protected'].items():assert digest(root/name)==sha,'Concurrent protected configuration change'
    for name,sha in m['baseline'].items():assert digest(root/name)==sha,'Concurrent source update: '+name
    candidate=backup/'candidate';candidate.mkdir(mode=0o700)
    with tarfile.open(payload)as tar:
        assert {x.name for x in tar}==set(files)
        for member in tar:
            assert member.isfile() and member.name in files and not Path(member.name).is_absolute() and '..' not in Path(member.name).parts
            assert member.name.startswith(('app/','config/','lang/','resources/views/','routes/','database/clubunio/','public/js/','public/css/','tools/'))
            b=tar.extractfile(member).read();assert hashlib.sha256(b.replace(b'\r\n',b'\n')).hexdigest()==files[member.name]
            path=candidate/member.name;path.parent.mkdir(parents=True,exist_ok=True);path.write_bytes(b)
            if path.suffix=='.php':run([PHP,'-l',str(path)])
    # Source files are non-secret. Encrypt environment and cached configuration in memory.
    key=Path('/root/clubunio-backups/master.key');assert key.is_file()and not key.is_symlink()
    secrets=['.env','bootstrap/cache/config.php','.env.postgresql.local']
    for name in secrets:
        r=subprocess.run(['openssl','enc','-aes-256-cbc','-salt','-pbkdf2','-iter','200000','-pass','file:'+str(key),'-out',str(backup/(name.replace('/','_')+'.enc'))],input=(root/name).read_bytes(),capture_output=True);assert r.returncode==0
    before=backup/'before';metadata={};changed=[];maintenance=False
    for name in files:
        p=root/name;assert not p.is_symlink()and p.resolve().is_relative_to(root)
        if p.exists():
            st=p.stat();metadata[name]=[st.st_uid,st.st_gid,st.st_mode&0o7777]
            dest=before/name;dest.parent.mkdir(parents=True,exist_ok=True);shutil.copy2(p,dest)
        else:metadata[name]=None
    # The source backup never contains runtime files or credentials.
    (backup/'metadata.json').write_text(json.dumps(metadata,indent=2));shutil.copy2(home/'manifest.json',backup/'manifest.json')
    config_stat=(root/'bootstrap/cache/config.php').stat();env_stat=(root/'.env').stat();pg_stat=(root/'.env.postgresql.local').stat()
    original_protected={name:digest(root/name)for name in m['protected']}
    try:
        assert not (root/'storage/framework/down').exists(),'Another maintenance operation is active'
        run([PHP,'artisan','down','--retry=10'],True);maintenance=True
        for name in files:
            dest=root/name;parents=[];parent=dest.parent
            while not parent.exists():parents.append(parent);parent=parent.parent
            for parent in reversed(parents):
                parent.mkdir(mode=0o750)
                run(['setfacl','-m','u:'+user+':r-x,g:users-rc:---',str(parent)])
                if name.startswith('public/'):run(['setfacl','-m','u:runcloud-www:r-x',str(parent)])
            temp=dest.with_name('.'+dest.name+'.promotion-20261202');assert not temp.exists()
            shutil.copyfile(candidate/name,temp);os.chmod(temp,0o640)
            if dest.exists():shutil.copystat(dest,temp);os.chown(temp,metadata[name][0],metadata[name][1])
            else:
                os.chown(temp,0,0);run(['setfacl','-m','u:'+user+':r--,g:users-rc:---',str(temp)])
                if name.startswith('public/'):run(['setfacl','-m','u:runcloud-www:r--',str(temp)])
            os.replace(temp,dest);changed.append(name)
        # Sealed builder preserves every old security/provider/DB value and adds only reviewed package flags/defaults.
        builder=home/'merge-config.php';assert hashlib.sha256(builder.read_bytes()).hexdigest()==m['config_builder_sha256']
        run([PHP,str(builder),str(root),env,json.dumps(m['tenant_ids'])])
        run([PHP,'artisan','route:cache'],True);run([PHP,'artisan','view:cache'],True)
        qa=json.loads(run([PHP,'tools/registration-representatives-native-qa.php',str(root),env],True));assert not qa['failed']and qa['rollback']and qa['outbound']==0
        routes=json.loads(run([PHP,'artisan','route:list','--path=planning/events','--json'],True));assert any(x['uri'].endswith('/restore')and x['method']=='POST'for x in routes)
        assert all(digest(root/name)==sha for name,sha in files.items())
        # These files are never regenerated or copied from DEV.
        for name in ['composer.lock','.env.postgresql.local']:
            if name in original_protected:assert digest(root/name)==original_protected[name], 'Protected file changed: '+name
        run([PHP,'artisan','up'],True);maintenance=False
        run(['systemctl','reload','php83rc-fpm'])
        receipt={'target':env,'files':len(files),'backup':str(backup),'source_commit':m['source_commit'],'registration_qa':qa,'route_registered':True,'provider_configuration_preserved':True}
        (backup/'installed.json').write_text(json.dumps(receipt,indent=2));(home/'code-installed.json').write_text(json.dumps(receipt,indent=2));print(json.dumps(receipt))
    except BaseException:
        for name in reversed(changed):
            dest=root/name;assert digest(dest)==files[name],'Concurrent change during rollback: '+name
            if metadata[name]is None:dest.unlink()
            else:
                shutil.copy2(before/name,dest);os.chown(dest,metadata[name][0],metadata[name][1]);os.chmod(dest,metadata[name][2])
        for name,st in [('.env',env_stat),('bootstrap/cache/config.php',config_stat),('.env.postgresql.local',pg_stat)]:
            r=subprocess.run(['openssl','enc','-d','-aes-256-cbc','-pbkdf2','-iter','200000','-pass','file:'+str(key),'-in',str(backup/(name.replace('/','_')+'.enc'))],capture_output=True);assert r.returncode==0
            dest=root/name;dest.write_bytes(r.stdout);os.chown(dest,st.st_uid,st.st_gid);os.chmod(dest,st.st_mode&0o7777)
        run([PHP,'artisan','route:cache'],True);run([PHP,'artisan','view:cache'],True)
        (backup/'rolled-back.json').write_text(json.dumps({'target':env,'sources_rolled_back':True,'additive_schema_retained':True}));raise
    finally:
        if maintenance:run([PHP,'artisan','up'],True)
if __name__=='__main__':main()

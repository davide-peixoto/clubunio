"""Pinned main code promotion; restored-copy QA and the PROD wrapper are mandatory."""
import base64, hashlib, json, os, shutil, subprocess, sys, time, uuid
from pathlib import Path

def sha(p): return hashlib.sha256(p.read_bytes()).hexdigest() if p.is_file() else None
def root_for(env):
    return Path('/var/www/svs-laravel/current').resolve() if env == 'dev' else Path('/home/runcloud/webapps/ClubUnio'+env.capitalize())
def check_name(name):
    p=Path(name)
    assert not p.is_absolute() and '..' not in p.parts
    assert name.startswith(('app/','bootstrap/','config/','routes/','resources/views/','lang/','public/','database/clubunio/'))
    assert name not in ['bootstrap/cache/config.php','public/.htaccess','public/index.php']
    assert not name.startswith(('bootstrap/cache/','public/storage/','public/uploads/')) and all(not part.startswith('.') for part in p.parts)
def main():
    import fcntl, pwd
    mode,env,payload,pin=sys.argv[1:]
    assert os.geteuid()==0 and mode in ['qa','install'] and env in ['dev','stage','prod']
    payload=Path(payload);home=payload.parent
    assert str(home)=='/root/clubunio-releases/main-'+env+'-20261209' and sha(payload)==pin
    os.umask(0o077)
    lock=open('/var/lock/clubunio-main-'+env+'.lock','a');fcntl.flock(lock,fcntl.LOCK_EX|fcntl.LOCK_NB)
    m=json.loads(payload.read_text());assert m['target']==env and len(m['source_commit'])==40
    (home/'qa-meta.json').write_text(json.dumps({k:m[k] for k in ['target','source_commit','tenant_id','origin']}))
    if env=='prod' and mode=='install':
        ticket=os.environ.get('CLUBUNIO_SVS_RELEASE_TICKET');assert ticket,'Fresh PROD wrapper ticket required'
        subprocess.run(['/usr/bin/python3','/root/clubunio-svs-production/release-gate/prod-release-svs-gate.py','authorize','--ticket',ticket,'--command-json',json.dumps(['/usr/bin/python3',str(Path(__file__).resolve()),*sys.argv[1:]])],check=True,capture_output=True)
    files={n:base64.b64decode(b) for n,b in m['files'].items()};assert set(files)==set(m['before'])
    for n,b in files.items():
        check_name(n);assert hashlib.sha256(b).hexdigest()==m['hashes'][n]
    php='/usr/bin/php' if env=='dev' and mode=='install' else '/RunCloud/Packages/php83rc/bin/php'
    user='www-data' if env=='dev' else 'clubunio-'+env
    root=root_for(env) if mode=='install' or env!='dev' else home/'native'
    def run(args,data=None,as_user=False,cwd=None,variables=None):
        r=subprocess.run((['runuser','-u',user,'--'] if as_user else [])+args,input=data,capture_output=True,cwd=cwd or root,env=variables,timeout=900)
        if r.stderr:
            with (home/'private-stderr.log').open('ab') as log:log.write(r.stderr+b'\n')
        if r.returncode:
            (home/'private-error.log').write_bytes(r.stdout+r.stderr)
            raise RuntimeError('Main promotion stopped; inspect private diagnostic: '+Path(args[0]).name)
        return r.stdout
    def sql(db,q):
        assert db=='postgres' or db=='clubunio_'+env or db.startswith('clubunio_identity_qa_')
        return run(['runuser','-u','postgres','--','psql','-X','-qAt','-v','ON_ERROR_STOP=1','-d',db],q.encode()).decode().strip()
    for n,b in files.items():
        p=home/'files'/n;p.parent.mkdir(parents=True,exist_ok=True);p.write_bytes(b)
        if p.suffix=='.php':run([php,'-l',str(p)])
    def runtime_pin(p):return hashlib.sha256(p.read_bytes().replace(b'\r\n',b'\n').replace(b'clubora.',b'clubunio.')).hexdigest() if p.is_file() else None
    for n,h in m['runtime_before'].items():assert runtime_pin(root/n)==h,'Unreviewed runtime change since inventory: '+n
    if mode=='qa':
        attempt=home/('qa-'+uuid.uuid4().hex);attempt.mkdir(mode=0o700)
        lab=attempt/'app';lab.mkdir(mode=0o700)
        for name in ['app','config','routes','resources','lang','database']:
            if (root/name).is_dir():shutil.copytree(root/name,lab/name,symlinks=True)
        (lab/'bootstrap/cache').mkdir(parents=True);(lab/'public').mkdir()
        for n in m['runtime_before']:
            if n.startswith('public/') and (root/n).is_file():
                p=lab/n;p.parent.mkdir(parents=True,exist_ok=True);shutil.copy2(root/n,p)
        for name in ['app.php','providers.php']:shutil.copy2(root/'bootstrap'/name,lab/'bootstrap'/name)
        for name in ['composer.json','composer.lock']:shutil.copy2(root/name,lab/name)
        vendor=Path('/home/runcloud/webapps/ClubUnioStage/vendor') if env=='dev' else root/'vendor'
        (lab/'vendor').symlink_to(vendor,target_is_directory=True)
        (lab/'tools').mkdir()
        checker=Path('/home/runcloud/webapps/ClubUnioStage/tools/check-translations.php') if env=='dev' else root/'tools/check-translations.php'
        shutil.copy2(checker,lab/'tools/check-translations.php')
        for n,b in files.items():
            p=lab/n;p.parent.mkdir(parents=True,exist_ok=True);p.write_bytes(b)
        for n in ['storage/framework/views','storage/framework/sessions','storage/framework/cache/data','storage/logs']:(lab/n).mkdir(parents=True,exist_ok=True)
        run([php,str(lab/'tools/check-translations.php')],cwd=lab)
        config_source=home/'dev-config.php' if env=='dev' else root/'bootstrap/cache/config.php'
        config=lab/'bootstrap/cache/config.php';shutil.copy2(config_source,config)
        # Only the public auth provider driver is promoted. All endpoints/secrets remain local.
        builder="""$c=require $argv[1];$c['auth']['providers']['clubunio_users']['driver']='clubunio-account';file_put_contents($argv[1],'<?php return '.var_export($c,true).';');"""
        run([php,'-r',builder,str(config)])
        if env=='dev':
            relocate="""$c=require $argv[1];$s=require '/home/runcloud/webapps/ClubUnioStage/bootstrap/cache/config.php';foreach(['host','port','sslmode','sslrootcert']as$k){$c['clubunio']['connection'][$k]=$s['clubunio']['connection'][$k];$c['database']['connections']['clubunio'][$k]=$s['clubunio']['connection'][$k];}file_put_contents($argv[1],'<?php return '.var_export($c,true).';');"""
            run([php,'-r',relocate,str(config)])
        dump=run(['runuser','-u','postgres','--','pg_dump','-Fc','--no-owner','--lock-wait-timeout=10s','clubunio_'+env])
        backup=attempt/'database.dump.enc';crypt=['openssl','enc','-aes-256-cbc','-salt','-pbkdf2','-iter','200000','-pass','file:/root/clubunio-backups/master.key']
        run(crypt+['-out',str(backup)],dump)
        plain=run(['openssl','enc','-d','-aes-256-cbc','-pbkdf2','-iter','200000','-pass','file:/root/clubunio-backups/master.key','-in',str(backup)])
        assert hashlib.sha256(dump).digest()==hashlib.sha256(plain).digest()
        db='clubunio_identity_qa_'+uuid.uuid4().hex[:12];role='clubunio_'+env+'_app';created=False;configured=False
        hba=Path(sql('postgres','SHOW hba_file'))
        rules=[f'host {db} {role} 0.0.0.0/0 scram-sha-256 # {db}\n',f'host {db} {role} ::/0 scram-sha-256 # {db}\n']
        try:
            run(['runuser','-u','postgres','--','createdb','-T','template0',db]);created=True
            sql('postgres',f'REVOKE ALL ON DATABASE {db} FROM PUBLIC;GRANT CONNECT ON DATABASE {db} TO {role}')
            run(['runuser','-u','postgres','--','pg_restore','--no-owner','--no-privileges','--exit-on-error','-d',db],plain)
            sql(db,f'GRANT USAGE ON SCHEMA clubunio TO {role};GRANT SELECT,INSERT,UPDATE,DELETE ON ALL TABLES IN SCHEMA clubunio TO {role};GRANT USAGE,SELECT ON ALL SEQUENCES IN SCHEMA clubunio TO {role}')
            hba.write_bytes(''.join(rules).encode()+hba.read_bytes());configured=True;sql('postgres','SELECT pg_reload_conf()')
            def fingerprints():
                return json.loads(sql(db,"CREATE TEMP TABLE fp(n text,h text);DO $$ DECLARE t record;h text;BEGIN FOR t IN SELECT tablename FROM pg_tables WHERE schemaname='clubunio' ORDER BY tablename LOOP EXECUTE format('SELECT md5(coalesce(string_agg(to_jsonb(r)::text,%L ORDER BY to_jsonb(r)::text),%L)) FROM clubunio.%I r','','',t.tablename)INTO h;INSERT INTO fp VALUES(t.tablename,h);END LOOP;END $$;SELECT coalesce(json_object_agg(n,h),'{}')FROM fp;"))
            before=fingerprints();variables=os.environ.copy()
            variables.update(APP_CONFIG_CACHE=str(config),APP_SERVICES_CACHE=str(attempt/'services.php'),APP_PACKAGES_CACHE=str(attempt/'packages.php'))
            output=run([php,str(home/'qa.php'),str(lab),str(home),db],variables=variables)
            (attempt/'qa-output-private.log').write_bytes(output)
            result=json.loads(output)
            assert result['native_checks']>=75 and result['rolled_back'] and result['provider_requests']==0 and fingerprints()==before
            result.update(target=env,payload_sha256=pin,qa_sha256=sha(home/'qa.php'),runner_sha256=sha(Path(__file__)),preserved_tables=len(before),restored_copy=True,backup_decrypt_verified=True,completed_epoch=time.time())
            (home/'qa-proof.json').write_text(json.dumps(result,indent=2));print(json.dumps(result))
        finally:
            if configured:
                b=hba.read_bytes()
                for rule in rules:assert b.count(rule.encode())==1;b=b.replace(rule.encode(),b'')
                hba.write_bytes(b);sql('postgres','SELECT pg_reload_conf()')
            if created:run(['runuser','-u','postgres','--','dropdb',db])
        return
    proof=json.loads((home/'qa-proof.json').read_text())
    assert proof['payload_sha256']==pin and proof['qa_sha256']==sha(home/'qa.php') and proof['runner_sha256']==sha(Path(__file__))
    assert proof['native_checks']>=75 and proof['rolled_back'] and proof['provider_requests']==0 and 0<=time.time()-proof['completed_epoch']<10800
    for n,h in m['protected'].items():assert sha(root/n)==h,'Protected configuration drift: '+n
    for n,h in m['before'].items():assert sha(root/n)==h,'Concurrent source change: '+n
    backup=home/('install-'+str(time.time_ns()));backup.mkdir(mode=0o700);before=backup/'before';metadata={}
    for n in [*files,'bootstrap/cache/config.php','bootstrap/cache/routes-v7.php']:
        p=root/n;assert not p.is_symlink()
        if p.exists():
            metadata[n]=p.stat();dest=before/n;dest.parent.mkdir(parents=True,exist_ok=True);shutil.copy2(p,dest)
    candidate_config=backup/'config.php'
    run([php,'-r',"$a=require $argv[1];$b=$a;$b['auth']['providers']['clubunio_users']['driver']='clubunio-account';file_put_contents($argv[2],'<?php return '.var_export($b,true).';');unset($a['auth']['providers']['clubunio_users']['driver'],$b['auth']['providers']['clubunio_users']['driver']);exit($a===$b?0:2);",str(root/'bootstrap/cache/config.php'),str(candidate_config)])
    values=dict(files);values['bootstrap/cache/config.php']=candidate_config.read_bytes();installed={};maintenance=False;directory_acls={};directory_modes={}
    try:
        assert not (root/'storage/framework/down').exists(),'Another maintenance operation is active'
        run([php,'artisan','down','--retry=10'],as_user=True);maintenance=True
        for n,b in values.items():
            p=root/n;parent=p.parent;parents=[]
            expected_before=m['protected']['bootstrap/cache/config.php'] if n=='bootstrap/cache/config.php' else m['before'][n]
            assert sha(p)==expected_before,'Concurrent source change before install: '+n
            while not parent.exists():parents.append(parent);parent=parent.parent
            for parent in reversed(parents):
                parent.mkdir(mode=0o750);parent.chmod(0o750)
                if env=='dev':
                    os.chown(parent,0,pwd.getpwnam(user).pw_gid)
                else:run(['setfacl','-m','u:'+user+':r-x,g:users-rc:---'+(',u:runcloud-www:r-x' if n.startswith('public/') else ''),str(parent)])
            if n not in metadata:
                for parent in reversed(list(p.parents)):
                    if parent==root or not parent.is_relative_to(root):continue
                    if subprocess.run(['runuser','-u',user,'--','test','-x',str(parent)],capture_output=True).returncode:
                        assert parent.is_dir() and not parent.is_symlink()
                        if env=='dev':
                            st=parent.stat();assert st.st_uid==0 and st.st_gid==pwd.getpwnam(user).pw_gid
                            directory_modes.setdefault(str(parent),st.st_mode & 0o7777);parent.chmod((st.st_mode & 0o7777)|0o050)
                        else:
                            directory_acls.setdefault(str(parent),run(['getfacl','--absolute-names','--access',str(parent)]))
                            run(['setfacl','-m','u:'+user+':r-x',str(parent)])
            tmp=p.with_name('.'+p.name+'.main-next')
            if tmp.exists():
                assert not tmp.is_symlink() and tmp.is_file() and tmp.stat().st_uid==0
                assert sha(tmp) in [hashlib.sha256(b).hexdigest(),expected_before], 'Unrecognized temporary source file'
                retained=backup/'interrupted'/n;retained.parent.mkdir(parents=True,exist_ok=True);tmp.replace(retained)
            if p.exists():shutil.copy2(p,tmp)
            else:
                tmp.touch();tmp.chmod(0o640);os.chown(tmp,0,pwd.getpwnam(user).pw_gid)
                if env!='dev':run(['setfacl','-m','u:'+user+':r--,g:users-rc:---'+(',u:runcloud-www:r--' if n.startswith('public/') else ''),str(tmp)])
            tmp.write_bytes(b)
            if n in metadata:
                os.chown(tmp,metadata[n].st_uid,metadata[n].st_gid)
                if 'system.posix_acl_access' in os.listxattr(p):assert os.getxattr(p,'system.posix_acl_access')==os.getxattr(tmp,'system.posix_acl_access')
            assert sha(p)==expected_before,'Concurrent source change during install: '+n
            tmp.replace(p);installed[n]=sha(p);run(['test','-r',str(p)],as_user=True)
        run([php,'artisan','route:cache'],as_user=True);run([php,'artisan','view:clear'],as_user=True)
        # Audit all inventoried application source, including unchanged native extensions.
        source=[n for n in m['runtime_before'] if (root/n).is_file() and n.startswith(('app/','config/','routes/','resources/views/','lang/','database/clubunio/','public/')) and n not in ['public/.htaccess','public/index.php']]
        probe_access="import json,os,sys;print(json.dumps([p for p in json.load(sys.stdin) if not os.access(p,os.R_OK)]))"
        unreadable=json.loads(run(['python3','-c',probe_access],json.dumps([str(root/n) for n in source]).encode(),as_user=True))
        for name in unreadable:
            p=Path(name);assert p.is_relative_to(root) and not p.is_symlink()
            for entry in [*reversed(list(p.parents)),p]:
                if entry==root or not entry.is_relative_to(root):continue
                directory=entry.is_dir();access='-x' if directory else '-r'
                if subprocess.run(['runuser','-u',user,'--','test',access,str(entry)],capture_output=True).returncode:
                    assert not entry.is_symlink()
                    if env=='dev':
                        st=entry.stat();assert st.st_uid==0 and st.st_gid==pwd.getpwnam(user).pw_gid
                        directory_modes.setdefault(str(entry),st.st_mode & 0o7777);entry.chmod((st.st_mode & 0o7777)|(0o050 if directory else 0o040))
                    else:
                        directory_acls.setdefault(str(entry),run(['getfacl','--absolute-names','--access',str(entry)]))
                        run(['setfacl','-m','u:'+user+':'+('r-x' if directory else 'r--'),str(entry)])
        assert not json.loads(run(['python3','-c',probe_access],json.dumps([str(root/n) for n in source]).encode(),as_user=True)), 'Application source is unreadable'
        probe="""require 'vendor/autoload.php';$a=require 'bootstrap/app.php';$a->make(Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap();$d=Illuminate\\Support\\Facades\\DB::connection('clubunio');if($d->selectOne('select current_database() n')->n!=='clubunio_'.$argv[1])exit(2);if(config('auth.providers.clubunio_users.driver')!=='clubunio-account')exit(3);$spec=(new App\\ClubUnio\\Api\\ApiDocumentation)->specification([]);if(($spec['components']['schemas']['website_organisation']['properties']['data']['items']['properties']['role']['type']??null)!=='string')exit(4);echo json_encode(['boot'=>true,'api_contract'=>true,'sql_role'=>$d->selectOne('select current_user n')->n]);"""
        readiness=json.loads(run([php,'-r',probe,env],as_user=True))
        assert all(sha(root/n)==hashlib.sha256(b).hexdigest() for n,b in values.items())
        for n,h in m['protected'].items():
            if n!='bootstrap/cache/config.php':assert sha(root/n)==h,'Protected value changed: '+n
        run([php,'artisan','up'],as_user=True);maintenance=False
        run(['systemctl','reload','php8.3-fpm' if env=='dev' else 'php83rc-fpm'])
        run(['curl','--fail','--silent','--output','/dev/null',m['origin']+'/up'])
        result={'target':env,'source_commit':m['source_commit'],'source_files':len(files),'native_checks':proof['native_checks'],'preserved_tables':proof['preserved_tables'],'readiness':readiness,'readable_source_files':len(source),'source_permission_repairs':len(unreadable),'health':200,'configuration_preserved_except_reviewed_auth_driver':True,'schema_changed':False,'live_business_writes':0,'hashes':{n:sha(root/n) for n in files}}
        (home/'installed.json').write_text(json.dumps(result,indent=2));print(json.dumps(result))
    except BaseException:
        for n,h in reversed(list(installed.items())):
            p=root/n;assert sha(p)==h,'Concurrent change prevents rollback'
            if n in metadata:
                shutil.copy2(before/n,p);os.chown(p,metadata[n].st_uid,metadata[n].st_gid)
            else:p.unlink()
        if 'bootstrap/cache/routes-v7.php' in metadata:shutil.copy2(before/'bootstrap/cache/routes-v7.php',root/'bootstrap/cache/routes-v7.php')
        for acl in directory_acls.values():run(['setfacl','--restore=-'],acl)
        for name,mode in directory_modes.items():Path(name).chmod(mode)
        run([php,'artisan','route:cache'],as_user=True);run([php,'artisan','view:clear'],as_user=True)
        run(['systemctl','reload','php8.3-fpm' if env=='dev' else 'php83rc-fpm'])
        (home/'rolled-back.json').write_text(json.dumps({'target':env,'source_rollback':True}));raise
    finally:
        if maintenance:run([php,'artisan','up'],as_user=True)
if __name__=='__main__':main()

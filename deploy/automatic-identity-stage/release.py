"""Backup, restored-copy QA and guarded Stage-only automatic identity release."""
import base64, fcntl, hashlib, json, os, pwd, re, shutil, subprocess, sys, time, uuid
from pathlib import Path

HOME = Path(__file__).resolve().parent
ROOT = Path('/home/runcloud/webapps/ClubUnioStage')
PHP = '/RunCloud/Packages/php83rc/bin/php'

def sha(path): return hashlib.sha256(path.read_bytes()).hexdigest() if path.is_file() else None

def main():
    assert os.geteuid()==0 and str(HOME)=='/root/clubunio-releases/automatic-identity-stage-20261208'
    mode=sys.argv[1];assert mode in ['qa','apply'];os.umask(0o077)
    lock=open('/var/lock/clubunio-stage-automatic-identity.lock','w');fcntl.flock(lock,fcntl.LOCK_EX|fcntl.LOCK_NB)
    manifest=json.loads((HOME/'payload.json').read_text());assert manifest['target']=='stage'
    payload_hash=sha(HOME/'payload.json');files={n:base64.b64decode(v)for n,v in manifest['files'].items()}
    assert len(files)==9 and 'app/ClubUnio/Services/AutomaticClubIdentity.php'in files
    def run(args,data=None,timeout=600):
        p=subprocess.run(args,input=data,capture_output=True,cwd=ROOT,timeout=timeout)
        if p.returncode:
            (HOME/'private-error.log').write_bytes(p.stdout+p.stderr)
            raise RuntimeError('Stage identity operation failed; inspect private log')
        return p.stdout
    def sql(db,q): return run(['runuser','-u','postgres','--','psql','-X','-qAt','-v','ON_ERROR_STOP=1','-d',db],q.encode()).decode().strip()
    for name,data in files.items():
        path=HOME/'files'/name;path.parent.mkdir(parents=True,exist_ok=True);path.write_bytes(data)
        run([PHP,'-l',str(path)])
    if mode=='qa':
        assert all(sha(ROOT/n)==h for n,h in manifest['before'].items()),'Concurrent Stage source change'
        dump=run(['runuser','-u','postgres','--','pg_dump','-Fc','--lock-wait-timeout=10s','clubunio_stage'])
        backup=HOME/('stage-before-'+str(time.time_ns())+'.dump.enc');key='/root/clubunio-backups/master.key'
        run(['openssl','enc','-aes-256-cbc','-salt','-pbkdf2','-iter','200000','-pass','file:'+key,'-out',str(backup)],dump)
        plain=run(['openssl','enc','-d','-aes-256-cbc','-pbkdf2','-iter','200000','-pass','file:'+key,'-in',str(backup)])
        assert hashlib.sha256(plain).digest()==hashlib.sha256(dump).digest()
        database='clubunio_identity_qa_'+uuid.uuid4().hex[:12];role='clubunio_stage_app'
        hba=Path(sql('postgres','SHOW hba_file'));rules=[f'host {database} {role} 0.0.0.0/0 scram-sha-256 # {database}\n',f'host {database} {role} ::/0 scram-sha-256 # {database}\n']
        created=False;configured=False
        try:
            run(['runuser','-u','postgres','--','createdb','-T','template0',database]);created=True
            sql('postgres',f'REVOKE ALL ON DATABASE {database} FROM PUBLIC; GRANT CONNECT ON DATABASE {database} TO {role}')
            run(['runuser','-u','postgres','--','pg_restore','--no-owner','--no-privileges','--exit-on-error','-d',database],plain)
            sql(database,f'GRANT USAGE ON SCHEMA clubunio TO {role}; GRANT SELECT,INSERT,UPDATE,DELETE ON ALL TABLES IN SCHEMA clubunio TO {role}; GRANT USAGE,SELECT ON ALL SEQUENCES IN SCHEMA clubunio TO {role};')
            hba.write_bytes(''.join(rules).encode()+hba.read_bytes());configured=True;sql('postgres','SELECT pg_reload_conf()')
            def fingerprints():
                query="""CREATE TEMP TABLE fingerprints(n text,h text); DO $$ DECLARE t record; h text; BEGIN FOR t IN SELECT tablename FROM pg_tables WHERE schemaname='clubunio' ORDER BY tablename LOOP EXECUTE format('SELECT md5(coalesce(string_agg(to_jsonb(r)::text,%L ORDER BY to_jsonb(r)::text),%L)) FROM clubunio.%I r','','',t.tablename) INTO h; INSERT INTO fingerprints VALUES(t.tablename,h); END LOOP; END $$; SELECT coalesce(json_object_agg(n,h),'{}') FROM fingerprints;"""
                return json.loads(sql(database,query))
            before=fingerprints();proof=json.loads(run([PHP,str(HOME/'qa.php'),str(ROOT),str(HOME),database]))
            assert proof['native_checks']>=25 and proof['rolled_back']and proof['provider_requests']==0
            assert fingerprints()==before,'Stage copy business data changed'
            proof.update(payload_sha256=payload_hash,qa_sha256=sha(HOME/'qa.php'),runner_sha256=sha(Path(__file__)),backup=str(backup),backup_decrypt_verified=True,restored_copy=True,preserved_tables=len(before))
            (HOME/'qa-proof.json').write_text(json.dumps(proof,indent=2));print(json.dumps(proof))
        finally:
            if configured:
                current=hba.read_bytes()
                for line in rules: assert current.count(line.encode())==1;current=current.replace(line.encode(),b'')
                hba.write_bytes(current);sql('postgres','SELECT pg_reload_conf()')
            if created:run(['runuser','-u','postgres','--','dropdb','--if-exists',database])
        return
    proof=json.loads((HOME/'qa-proof.json').read_text());assert proof['payload_sha256']==payload_hash and proof['native_checks']>=25
    assert proof['qa_sha256']==sha(HOME/'qa.php') and proof['runner_sha256']==sha(Path(__file__))
    names=list(files)+['.env','bootstrap/cache/config.php'];before={n:sha(ROOT/n)for n in names}
    assert all(before[n]==h for n,h in manifest['before'].items()),'Concurrent Stage source change'
    prod=Path('/home/runcloud/webapps/ClubUnioProd');prod_before={n:sha(prod/n)for n in names+['bootstrap/cache/routes-v7.php']}
    backup=HOME/('apply-'+str(time.time_ns()));backup.mkdir(mode=0o700);metadata={}
    for n in names:
        path=ROOT/n;assert not path.is_symlink()
        if path.exists():
            metadata[n]=path.stat();dest=backup/'before'/n;dest.parent.mkdir(parents=True,exist_ok=True);shutil.copy2(path,dest);dest.chmod(0o600)
    key='CLUBUNIO_AUTOMATIC_IDENTITY_TENANT_IDS';env=(ROOT/'.env').read_text();existing=re.findall('^'+key+'=(.*)$',env,re.M)
    assert existing in [[],['3']],'Different automatic-identity scope requires review'
    values=dict(files);values['.env']=(env if existing else env.rstrip()+'\n'+key+'=3\n').encode()
    config=backup/'candidate.php'
    code='$c=require $argv[1];if(($c["app"]["url"]??null)!=="https://stage.clubunio.com"||($c["database"]["connections"]["clubunio"]["database"]??null)!=="clubunio_stage")exit(3);$c["clubunio-verein-oidc"]["automatic_identity_tenant_ids"]=[3];file_put_contents($argv[2],"<?php return ".var_export($c,true).";\n");'
    run([PHP,'-r',code,str(ROOT/'bootstrap/cache/config.php'),str(config)]);values['bootstrap/cache/config.php']=config.read_bytes()
    compare='$a=require $argv[1];$b=require $argv[2];unset($a["clubunio-verein-oidc"]["automatic_identity_tenant_ids"],$b["clubunio-verein-oidc"]["automatic_identity_tenant_ids"]);exit($a===$b?0:1);'
    run([PHP,'-r',compare,str(ROOT/'bootstrap/cache/config.php'),str(config)])
    installed={}
    try:
        for n,data in values.items():
            path=ROOT/n;assert sha(path)==before[n],'Concurrent Stage change: '+n
            tmp=path.with_name('.'+path.name+'.identity-next');assert not tmp.exists();path.parent.mkdir(parents=True,exist_ok=True)
            if path.exists():shutil.copy2(path,tmp)
            tmp.write_bytes(data)
            if n in metadata:os.chown(tmp,metadata[n].st_uid,metadata[n].st_gid)
            else:
                os.chown(tmp,0,pwd.getpwnam('clubunio-stage').pw_gid);tmp.chmod(0o640)
                run(['setfacl','-m','u:clubunio-stage:r--',str(tmp)])
            tmp.replace(path);installed[n]=sha(path)
        read=r'''<?php $r='/home/runcloud/webapps/ClubUnioStage';require $r.'/vendor/autoload.php';$a=require $r.'/bootstrap/app.php';$a->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();if(config('database.connections.clubunio.database')!=='clubunio_stage'||config('clubunio-verein-oidc.automatic_identity_tenant_ids')!==[3])exit(3);$s=app(App\ClubUnio\Services\AutomaticClubIdentity::class);$t=App\ClubUnio\Models\Tenant::findOrFail(3);if(!$s->enabled($t)||$t->slug!=='sv-sissach-refresh')exit(4);foreach(['de','en']as$l){app()->setLocale($l);if(trans('identity_registration.automatic_accepted')==='identity_registration.automatic_accepted')exit(5);}echo json_encode(['target'=>'stage','tenant_id'=>3,'automatic_identity'=>true,'languages'=>['de','en'],'writes'=>0]);'''
        readiness=json.loads(run(['runuser','-u','clubunio-stage','--',PHP],read.encode()))
        run(['systemctl','reload','php83rc-fpm']);run(['curl','--fail','--silent','--output','/dev/null','https://stage.clubunio.com/up'])
        assert all(sha(prod/n)==h for n,h in prod_before.items()),'Concurrent PROD change'
        result={'target':'stage','runtime_files':len(files),'qa':proof,'readiness':readiness,'prod_files_unchanged':True,'other_cached_config_preserved':True,'health':200,'backup':str(backup),'payload_sha256':payload_hash,'live_database_writes':0}
        (HOME/'complete.json').write_text(json.dumps(result,indent=2));print(json.dumps(result))
    except BaseException:
        for n,h in reversed(list(installed.items())):
            path=ROOT/n;assert sha(path)==h,'Concurrent rollback change'
            if n in metadata:shutil.copy2(backup/'before'/n,path);os.chown(path,metadata[n].st_uid,metadata[n].st_gid);path.chmod(metadata[n].st_mode&0o7777)
            else:path.unlink()
        run(['systemctl','reload','php83rc-fpm']);raise

if __name__=='__main__':main()

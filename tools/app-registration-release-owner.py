"""Exact native App registration package: fresh-copy rehearsal; ticket-bound production application."""
import base64
import hashlib
import json
import os
from pathlib import Path
import pwd
import shutil
import subprocess
import sys
import uuid

HOME=Path('/root/clubunio-releases/app-registration-final-20261205')
PHP='/RunCloud/Packages/php83rc/bin/php'
GATE='/root/clubunio-svs-production/release-gate/prod-release-svs-gate.py'

def sha(path):return hashlib.sha256(path.read_bytes()).hexdigest()if path.is_file()else None

def main():
    assert os.geteuid()==0 and len(sys.argv)==5
    env,action,payload_pin,qa_pin=sys.argv[1:]
    assert env in ['stage','prod'] and action in ['rehearse','apply']
    os.umask(0o077)
    folder=HOME/env;folder.mkdir(mode=0o700,exist_ok=True)
    payload=HOME/(env+'-payload.json');assert sha(payload)==payload_pin
    qa=HOME/'app-registration-native-qa.php';assert sha(qa)==qa_pin
    data=json.loads(payload.read_text());assert data['target']==env
    assert sha(HOME/'identity-service.json')==data['service_credentials_sha256']
    service=json.loads((HOME/'identity-service.json').read_text())
    root=Path('/home/runcloud/webapps/ClubUnio'+env.capitalize());assert data['root']==str(root)
    def run(args,stdin=None,cwd=None):
        p=subprocess.run(args,input=stdin,capture_output=True,cwd=cwd)
        if p.returncode:
            (folder/'private-error.log').write_bytes(p.stdout+p.stderr)
            raise RuntimeError('Release command stopped; private diagnostics retained')
        return p.stdout
    def sql(db,q):return run(['runuser','-u','postgres','--','psql','-X','-qAt','-v','ON_ERROR_STOP=1','-d',db],q.encode()).decode().strip()
    def fingerprints(db):
        names=json.loads(sql(db,"select json_agg(tablename order by tablename) from pg_tables where schemaname='clubunio'"))
        return {n:sql(db,'select md5(coalesce(string_agg(to_jsonb(t)::text,\'\' order by to_jsonb(t)::text),\'\')) from clubunio."'+n+'" t')for n in names}
    def configpatch(path,testing_db=None,testing_user='',testing_password=''):
        code=r'''$p=$argv[1];$c=require $p;$x=&$c['clubunio-mobile']['public_identity'];$x['enabled']=true;$x['registration_enabled']=true;$x['keycloak_registration_enabled']=true;
$x['registration_only_tenant_slugs']=array_values(array_unique([...($x['registration_only_tenant_slugs']??[]),...array_diff(['sv-sissach'],$x['tenant_slugs'])]));
$x['origins']=array_values(array_unique([...$x['origins'],$c['clubunio-verein-oidc']['origin']]));
$x['tenant_slugs']=array_values(array_unique([...$x['tenant_slugs'],'sv-sissach']));
$svc=json_decode(file_get_contents($argv[3]),true,32,JSON_THROW_ON_ERROR);
$c['clubunio-keycloak-migration']['client']=$svc['client'];$c['clubunio-keycloak-migration']['secret']=$svc['secret'];
if($argv[2]!==''){
$qa=json_decode(stream_get_contents(STDIN),true,32,JSON_THROW_ON_ERROR);
foreach($c['database']['connections'] as &$db)if(($db['driver']??'')==='pgsql'){$db['host']='127.0.0.1';$db['port']=5432;$db['database']=$argv[2];$db['username']=$qa['user'];$db['password']=$qa['password'];$db['url']=null;$db['sslmode']='disable';unset($db['sslrootcert']);}
$c['clubunio']['connection']=$c['database']['connections']['clubunio'];
$c['app']['env']='testing';$c['cache']['default']='array';$c['session']['driver']='array';$c['logging']['default']='null';$c['queue']['default']='sync';$c['mail']['default']='array';
}file_put_contents($p,"<?php return ".var_export($c,true).";");'''
        run([PHP,'-r',code,str(path),testing_db or '',str(HOME/'identity-service.json')],json.dumps({'user':testing_user,'password':testing_password}).encode())
    for n,expected in data['before'].items():assert sha(root/n)==expected,'Native source changed: '+n
    for n,expected in data['protected'].items():assert sha(root/n)==expected,'Private configuration changed'
    if action=='rehearse':
        assert not(folder/'copy-proof-fpm.json').exists(),'Fresh release evidence required'
        dump=run(['runuser','-u','postgres','--','pg_dump','-Fc','--lock-wait-timeout=10s','clubunio_'+env])
        cipher=folder/'database-fpm.dump.enc'
        run(['openssl','enc','-aes-256-cbc','-pbkdf2','-iter','200000','-salt','-pass','file:/root/clubunio-backups/master.key','-out',str(cipher)],dump)
        assert run(['openssl','enc','-d','-aes-256-cbc','-pbkdf2','-iter','200000','-pass','file:/root/clubunio-backups/master.key','-in',str(cipher)])==dump
        name='clubunio_app_identity_qa_'+uuid.uuid4().hex[:8]
        role=name+'_app';secret=uuid.uuid4().hex+uuid.uuid4().hex
        lab=folder/('laboratory-'+uuid.uuid4().hex[:8]);lab.mkdir(mode=0o700)
        run(['runuser','-u','postgres','--','createdb','-T','template0',name])
        try:
            sql(name,"CREATE ROLE "+role+" LOGIN NOSUPERUSER NOCREATEDB NOCREATEROLE NOINHERIT NOREPLICATION PASSWORD '"+secret+"'")
            sql(name,'REVOKE ALL ON DATABASE '+name+' FROM PUBLIC')
            run(['runuser','-u','postgres','--','pg_restore','--exit-on-error','--no-owner','--no-privileges','-d',name],dump)
            sql(name,'GRANT CONNECT ON DATABASE '+name+' TO '+role+'; GRANT USAGE ON SCHEMA clubunio TO '+role+'; GRANT ALL ON ALL TABLES IN SCHEMA clubunio TO '+role+'; GRANT ALL ON ALL SEQUENCES IN SCHEMA clubunio TO '+role)
            for directory in ['app','bootstrap','config','database','routes','resources','lang']:
                shutil.copytree(root/directory,lab/directory,ignore=shutil.ignore_patterns('cache')if directory=='bootstrap'else None)
            run(['cp','-al',str(root/'vendor'),str(lab/'vendor')])
            shutil.copy2(root/'composer.json',lab/'composer.json')
            shutil.copy2(root/'composer.lock',lab/'composer.lock')
            shutil.copy2(root/'artisan',lab/'artisan')
            for d in ['bootstrap/cache','storage/framework/cache/data','storage/framework/sessions','storage/framework/views','storage/logs','storage/app/private']:(lab/d).mkdir(parents=True,exist_ok=True)
            cfg=lab/'bootstrap/cache/config.php';shutil.copy2(root/'bootstrap/cache/config.php',cfg);configpatch(cfg,name,role,secret)
            for n,encoded in data['files'].items():
                path=lab/n;path.parent.mkdir(parents=True,exist_ok=True);path.write_bytes(base64.b64decode(encoded))
                if n.endswith('.php'):run([PHP,'-l',str(path)])
            before=fingerprints(name)
            output=run([PHP,str(qa),str(lab),name],cwd=lab)
            (folder/'native-qa-private.log').write_bytes(output)
            result=json.loads(output)
            assert result['passed'] and result['actual_provider_calls']==0 and result['emails_sent']==0
            assert fingerprints(name)==before,'Copy QA left business changes'
            proof={'passed':True,'target':env,'payload_sha256':payload_pin,'qa_sha256':qa_pin,'native_qa':result,
                   'preserved_tables':len(before),'backup_cipher_sha256':sha(cipher),'owner_sha256':sha(Path(__file__)),'live_writes':False}
            (folder/'copy-proof-fpm.json').write_text(json.dumps(proof,indent=2));print(json.dumps(proof))
        finally:
            run(['runuser','-u','postgres','--','dropdb',name])
            sql('postgres','DROP ROLE IF EXISTS '+role)
            assert lab.resolve().is_relative_to(folder.resolve());shutil.rmtree(lab)
        return
    if env=='prod':
        run(['/usr/bin/python3',GATE,'authorize','--ticket',os.environ['CLUBUNIO_SVS_RELEASE_TICKET'],
             '--command-json',json.dumps(['/usr/bin/python3',*sys.argv])])
    proof=json.loads((folder/'copy-proof-fpm.json').read_text())
    assert proof['passed'] and proof['payload_sha256']==payload_pin and proof['qa_sha256']==qa_pin and proof['owner_sha256']==sha(Path(__file__))
    assert not(folder/'applied.json').exists()
    user='clubunio-'+env
    backup=folder/'source-before';backup.mkdir(mode=0o700)
    for n in [*data['files'],'.env','bootstrap/cache/config.php']:
        if(root/n).is_file():
            dst=backup/n;dst.parent.mkdir(parents=True,exist_ok=True);shutil.copy2(root/n,dst)
    for n,encoded in data['files'].items():
        dest=root/n;dest.parent.mkdir(parents=True,exist_ok=True)
        temp=dest.with_name('.'+dest.name+'.identity-next');assert not temp.exists()
        if dest.exists():shutil.copy2(dest,temp);os.chown(temp,dest.stat().st_uid,dest.stat().st_gid)
        else:
            temp.touch(mode=0o640);run(['setfacl','-m','u:'+user+':r--,g:users-rc:---',str(temp)])
        temp.write_bytes(base64.b64decode(encoded));os.replace(temp,dest)
    configpatch(root/'bootstrap/cache/config.php')
    flags={'CLUBUNIO_MOBILE_IDENTITY_ENABLED':'true','CLUBUNIO_MOBILE_IDENTITY_REGISTRATION_ENABLED':'true','CLUBUNIO_MOBILE_IDENTITY_KEYCLOAK_REGISTRATION_ENABLED':'true'}
    flags.update({'CLUBUNIO_KEYCLOAK_MIGRATION_CLIENT':service['client'],'CLUBUNIO_KEYCLOAK_MIGRATION_SECRET':service['secret']})
    code="$c=require $argv[1];echo json_encode(array_intersect_key($c['clubunio-mobile']['public_identity'],array_flip(['origins','tenant_slugs','registration_only_tenant_slugs'])));"
    values=json.loads(run([PHP,'-r',code,str(root/'bootstrap/cache/config.php')]))
    flags['CLUBUNIO_MOBILE_IDENTITY_ORIGINS']=','.join(values['origins']);flags['CLUBUNIO_MOBILE_IDENTITY_TENANT_SLUGS']=','.join(values['tenant_slugs'])
    flags['CLUBUNIO_MOBILE_IDENTITY_REGISTRATION_ONLY_TENANT_SLUGS']=','.join(values['registration_only_tenant_slugs'])
    path=root/'.env';lines=[x for x in path.read_text().splitlines()if x.split('=',1)[0]not in flags]
    path.write_text('\n'.join(lines)+'\n'+'\n'.join(k+'='+v for k,v in flags.items())+'\n')
    # Unrelated cached configuration must be byte-equivalent after removing only the exact reviewed keys.
    compare=r'''$c=require $argv[1];foreach(['enabled','registration_enabled','keycloak_registration_enabled','origins','tenant_slugs','registration_only_tenant_slugs']as$k)unset($c['clubunio-mobile']['public_identity'][$k]);unset($c['clubunio-keycloak-migration']['client'],$c['clubunio-keycloak-migration']['secret']);echo hash('sha256',serialize($c));'''
    assert run([PHP,'-r',compare,str(backup/'bootstrap/cache/config.php')])==run([PHP,'-r',compare,str(root/'bootstrap/cache/config.php')])
    run(['runuser','-u',user,'--',PHP,'artisan','route:cache'],cwd=root)
    run(['systemctl','reload','php83rc-fpm'])
    # Actual runtime user must read the new source/config and bootstrap successfully.
    code="require 'vendor/autoload.php';$app=require 'bootstrap/app.php';$app->make(Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap();if(!app(App\\ClubUnio\\Mobile\\MobileKeycloakRegistration::class)->configured())exit(3);echo 'ready';"
    assert run(['runuser','-u',user,'--',PHP,'-r',code],cwd=root)==b'ready'
    result={'passed':True,'target':env,'files':len(data['files']),'payload_sha256':payload_pin,'provider_calls':0,'emails_sent':0}
    (folder/'applied.json').write_text(json.dumps(result,indent=2));print(json.dumps(result))

if __name__=='__main__':main()

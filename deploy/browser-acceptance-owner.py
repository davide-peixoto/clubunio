"""Isolated synthetic data preparation/retirement. Every PROD live action requires a sealed gate ticket."""
import hashlib,json,os,re,secrets,shutil,socket,subprocess,sys,time,uuid
from pathlib import Path
HOME=Path('/root/clubunio-releases/browser-acceptance-20261204')
PHP='/RunCloud/Packages/php83rc/bin/php'
GATE='/root/clubunio-svs-production/release-gate/prod-release-svs-gate.py'


def need(value,message):
    if not value:raise RuntimeError(message)


def main():
    need(os.geteuid()==0 and socket.getfqdn()=='vps.clubunio.com' and len(sys.argv)==3,'VPS root required')
    env,mode=sys.argv[1:];need(env in ['stage','prod'] and mode in ['rehearse-prepare','prepare','rehearse-retire','retire'],'Wrong scope')
    rehearsal=mode.startswith('rehearse-');action=mode.removeprefix('rehearse-');database='clubunio_'+env
    if env=='prod' and not rehearsal:
        ticket=os.environ.get('CLUBUNIO_SVS_RELEASE_TICKET');need(ticket,'Tested release gate required')
        subprocess.run(['/usr/bin/python3',GATE,'authorize','--ticket',ticket,'--command-json',json.dumps(['/usr/bin/python3',str(Path(__file__).resolve()),*sys.argv[1:]])],check=True,capture_output=True)
    root=Path('/home/runcloud/webapps/ClubUnio'+env.capitalize());qa=99412041 if env=='stage' else 99412042
    os.umask(0o077);runhome=HOME/(env+'-'+mode+'-'+str(time.time_ns()));runhome.mkdir(mode=0o700)
    def run(args,data=None,child_env=None):
        result=subprocess.run(args,input=data,capture_output=True,cwd=root,env=child_env)
        if result.returncode:
            (runhome/'private-error.log').write_bytes(result.stdout+result.stderr)
            raise RuntimeError('QA command failed; private diagnostic retained')
        return result.stdout
    def sql(db,query):
        need(db==database or re.fullmatch('clubunio_browser_'+env+'_[a-f0-9]{8}',db),'Unsafe database')
        return run(['runuser','-u','postgres','--','psql','-X','-qAt','-v','ON_ERROR_STOP=1','-d',db],query.encode()).decode().strip()
    def sha(path):return hashlib.sha256(path.read_bytes()).hexdigest()
    config=root/'bootstrap/cache/config.php';pin=sha(config)
    prepared=HOME/('rehearsal-'+env+'-'+action+'.json')
    if not rehearsal:
        p=json.loads(prepared.read_text());need(p['passed'] and p['config_before']==pin and p['fixture_sha256']==sha(HOME/'browser-acceptance-fixture.php'),'Fresh target rehearsal required')
    target=database;created=False;copy_role=None;copy_credentials=None;complete_success=False
    try:
        if rehearsal:
            key=Path('/root/clubunio-backups/master.key');need(key.is_file() and not key.stat().st_mode&0o077,'Private backup key')
            dump=run(['runuser','-u','postgres','--','pg_dump','-Fc','--lock-wait-timeout=10s',database])
            crypt=['openssl','enc','-aes-256-cbc','-pbkdf2','-iter','200000','-pass','file:'+str(key)]
            enc=run(crypt+['-salt'],dump);(runhome/'database.dump.enc').write_bytes(enc)
            restored=run(crypt+['-d'],enc);need(hashlib.sha256(restored).digest()==hashlib.sha256(dump).digest(),'Backup roundtrip')
            run(['pg_restore','--file=/dev/null'],restored)
            target='clubunio_browser_'+env+'_'+uuid.uuid4().hex[:8]
            run(['runuser','-u','postgres','--','createdb','-T','template0',target]);created=True
            run(['runuser','-u','postgres','--','psql','-X','-q','-v','ON_ERROR_STOP=1','-d','postgres','-c','REVOKE ALL ON DATABASE '+target+' FROM PUBLIC; GRANT CONNECT ON DATABASE '+target+' TO clubunio_'+env+'_app;'])
            run(['runuser','-u','postgres','--','pg_restore','--no-owner','--exit-on-error','-d',target],restored)
            candidate_role='qa_browser_'+env+'_'+uuid.uuid4().hex[:8];password=secrets.token_hex(32)
            run(['runuser','-u','postgres','--','psql','-X','-q','-v','ON_ERROR_STOP=1','-d','postgres'],
                ("CREATE ROLE "+candidate_role+" LOGIN NOSUPERUSER NOCREATEDB NOCREATEROLE NOREPLICATION NOBYPASSRLS CONNECTION LIMIT 2 PASSWORD '"+password+"';").encode())
            copy_role=candidate_role
            sql(target,'GRANT CONNECT ON DATABASE '+target+' TO '+copy_role+'; GRANT USAGE ON SCHEMA clubunio TO '+copy_role+'; GRANT SELECT,INSERT,UPDATE,DELETE ON ALL TABLES IN SCHEMA clubunio TO '+copy_role+'; GRANT USAGE,SELECT ON ALL SEQUENCES IN SCHEMA clubunio TO '+copy_role+'; REVOKE ALL ON clubunio.admission_invoice_snapshots FROM '+copy_role+'; GRANT SELECT,INSERT ON clubunio.admission_invoice_snapshots TO '+copy_role+';')
            copy_credentials=runhome/'copy-credentials.json';copy_credentials.write_text(json.dumps({'database':target,'username':copy_role,'password':password}));copy_credentials.chmod(0o600)
        def fingerprint():
            meta=json.loads(sql(target,"SELECT json_agg(x) FROM (SELECT t.table_name,array_agg(k.column_name ORDER BY k.ordinal_position) FILTER(WHERE k.column_name IS NOT NULL) keys FROM information_schema.tables t LEFT JOIN information_schema.table_constraints c ON c.table_schema=t.table_schema AND c.table_name=t.table_name AND c.constraint_type='PRIMARY KEY' LEFT JOIN information_schema.key_column_usage k ON k.constraint_name=c.constraint_name AND k.table_schema=c.table_schema AND k.table_name=c.table_name WHERE t.table_schema='clubunio' AND t.table_type='BASE TABLE' GROUP BY t.table_name) x"))
            pieces=[]
            for row in meta:
                name=row['table_name'];need(re.fullmatch('[A-Za-z0-9_]+',name),'Unsafe table name')
                keys=row['keys'];key='jsonb_build_array('+','.join('t."'+n+'"' for n in keys)+')'if keys else'to_jsonb(t)'
                where=''
                if action=='retire':
                    where=" WHERE coalesce(to_jsonb(t)->>'tenant_id','')<>'"+str(qa)+"' AND NOT EXISTS (SELECT 1 FROM clubunio.accounts qa WHERE qa.username LIKE 'qa-browser-"+env+"-%-20261204@example.invalid' AND ((to_jsonb(t)->>'account_id')=qa.id::text OR ('"+name+"'='accounts' AND (to_jsonb(t)->>'id')=qa.id::text)))"
                pieces.append("SELECT '"+name+"' AS name,(SELECT coalesce(jsonb_object_agg(k,v),'{}') FROM (SELECT md5(("+key+")::text) k,md5(to_jsonb(t)::text) v FROM clubunio.\""+name+'\" t'+where+") q) AS items")
            return json.loads(sql(target,'SELECT jsonb_object_agg(name,items) FROM ('+' UNION ALL '.join(pieces)+') all_tables'))
        before=fingerprint()if rehearsal else None
        if not rehearsal and action=='retire':run(['/usr/bin/python3',str(HOME/'browser-acceptance-identities.py'),env,'disable'])
        args=[PHP,str(HOME/'browser-acceptance-fixture.php'),str(root),env,action]+([target]if rehearsal else[])
        child_env=os.environ.copy()
        if copy_credentials:child_env['CLUBUNIO_BROWSER_COPY_CREDENTIALS']=str(copy_credentials)
        result=json.loads(run(args,child_env=child_env))
        if rehearsal:
            after=fingerprint()
            for table,old in before.items():
                need(all(after[table].get(k)==v for k,v in old.items()),'Existing data altered: '+table)
            proof={'passed':True,'target':env,'phase':action,'original_tables_preserved':len(before),'original_rows_preserved':sum(len(v)for v in before.values()),'config_before':pin,'fixture_sha256':sha(HOME/'browser-acceptance-fixture.php'),'backup_verified':True,'copy_database':target,'result':result}
            prepared.write_text(json.dumps(proof,indent=2));print(json.dumps(proof));return
        # Ephemeral QA-only canonical representative enablement, never change real tenant entries.
        temp=runhome/'config-next.php'
        code=r'''$c=require $argv[1];$id=(int)$argv[3];$a=$c['clubunio-representatives']['tenant_ids'];$users=json_decode(file_get_contents($argv[5]),true,512,JSON_THROW_ON_ERROR)['users'];$fixture=json_decode(file_get_contents($argv[6]),true,512,JSON_THROW_ON_ERROR);if($argv[4]==='prepare'){$a[]=$id;$a=array_values(array_unique($a));}else{$a=array_values(array_filter($a,fn($v)=>$v!==$id));}foreach($users as $role=>$u){$subject=$u['subject'];$account=$fixture['accounts'][$role];$existing=$c['clubunio-verein-oidc']['subjects'][$subject]??null;if($existing!==null&&$existing!==$account)throw new LogicException('Foreign subject collision');if($argv[4]==='prepare')$c['clubunio-verein-oidc']['subjects'][$subject]=$account;else unset($c['clubunio-verein-oidc']['subjects'][$subject]);}$c['clubunio-representatives']['tenant_ids']=$a;file_put_contents($argv[2],'<?php return '.var_export($c,true).';'.PHP_EOL);'''
        run([PHP,'-r',code,str(config),str(temp),str(qa),action,str(HOME/('identities-'+env+'.json')),str(HOME/('fixture-'+env+'-'+action+'.json'))]);need(sha(config)==pin,'Concurrent config change')
        key=Path('/root/clubunio-backups/master.key');crypt=['openssl','enc','-aes-256-cbc','-pbkdf2','-iter','200000','-pass','file:'+str(key)]
        encrypted=run(crypt+['-salt'],config.read_bytes());need(run(crypt+['-d'],encrypted)==config.read_bytes(),'Config backup roundtrip');(runhome/'config.before.enc').write_bytes(encrypted)
        replacement=config.with_name('.config.browser-qa-next.php');need(not replacement.exists(),'Occupied temporary config')
        shutil.copy2(config,replacement);st=config.stat();os.chown(replacement,st.st_uid,st.st_gid);replacement.write_bytes(temp.read_bytes());os.replace(replacement,config);temp.unlink()
        if action=='prepare':run(['/usr/bin/python3',str(HOME/'browser-acceptance-identities.py'),env,'enable'])
        proof={'passed':True,'target':env,'phase':action,'backup':str(runhome),'config_before':pin,'config_after':sha(config),'result':result,'outbound':0}
        (HOME/('complete-'+env+'-'+action+'.json')).write_text(json.dumps(proof,indent=2));complete_success=True;print(json.dumps(proof))
    finally:
        if not rehearsal and action=='prepare' and not complete_success:
            run(['/usr/bin/python3',str(HOME/'browser-acceptance-identities.py'),env,'disable'])
        if created:run(['runuser','-u','postgres','--','dropdb',target])
        if copy_role:run(['runuser','-u','postgres','--','psql','-X','-q','-v','ON_ERROR_STOP=1','-d','postgres'],('DROP ROLE '+copy_role+';').encode())
        if copy_credentials:copy_credentials.unlink(missing_ok=True)


if __name__=='__main__':main()

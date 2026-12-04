"""Back up/rehearse/apply additive owner-support DDL on DEV/Stage only."""
import base64, hashlib, json, os, re, subprocess, sys, uuid
from pathlib import Path

MIGRATION='2026_12_04_080000_owner_erpnext_support'
def main():
    mode,env=sys.argv[1:];assert os.geteuid()==0 and env in ['dev','stage']and mode in ['prepare','cleanup','apply']
    os.umask(0o077);home=Path('/root/clubunio-releases/owner-support-test-'+env+'-20261204');home.mkdir(mode=0o700,exist_ok=True)
    payload=Path('/root/clubunio-releases/owner-support-test-'+env+'-payload.json');m=json.loads(payload.read_text());assert m['target']==env
    def run(args,data=None):
        p=subprocess.run(args,input=data,capture_output=True,timeout=600)
        if p.returncode:(home/'database-private.log').write_bytes(p.stdout+p.stderr);raise RuntimeError('Database check stopped; private diagnostic retained')
        return p.stdout
    def sql(db,q):return run(['runuser','-u','postgres','--','psql','-X','-qAt','-v','ON_ERROR_STOP=1','-d',db],q.encode()).decode().strip()
    role='clubunio_'+env+'_app';target='clubunio_'+env
    if mode=='cleanup':
        p=home/'lease.json'
        if not p.exists():print(json.dumps({'cleanup':True}));return
        lease=json.loads(p.read_text());db=lease['database'];assert re.fullmatch('clubunio_owner_qa_[a-f0-9]{12}',db)
        hba=Path(lease['hba']);old=hba.read_bytes()
        for line in lease['rules']:
            assert old.count(line.encode())<=1;old=old.replace(line.encode(),b'')
        hba.write_bytes(old);sql('postgres','SELECT pg_reload_conf()')
        run(['runuser','-u','postgres','--','dropdb','--if-exists',db]);p.unlink();print(json.dumps({'cleanup':True}));return
    if mode=='prepare':
        assert not(home/'lease.json').exists(),'Previous rehearsal needs cleanup'
        dump=run(['runuser','-u','postgres','--','pg_dump','-Fc','--lock-wait-timeout=10s',target])
        dest=home/'database-before.dump.enc';key='/root/clubunio-backups/master.key'
        run(['openssl','enc','-aes-256-cbc','-salt','-pbkdf2','-iter','200000','-pass','file:'+key,'-out',str(dest)],dump)
        plain=run(['openssl','enc','-d','-aes-256-cbc','-pbkdf2','-iter','200000','-pass','file:'+key,'-in',str(dest)])
        assert hashlib.sha256(plain).digest()==hashlib.sha256(dump).digest()
        db='clubunio_owner_qa_'+uuid.uuid4().hex[:12]
        run(['runuser','-u','postgres','--','createdb','-T','template0',db])
        hba=Path(sql('postgres','SHOW hba_file'));rules=[f'host {db} {role} 0.0.0.0/0 scram-sha-256 # owner-test-copy\n',f'host {db} {role} ::/0 scram-sha-256 # owner-test-copy\n']
        (home/'lease.json').write_text(json.dumps({'database':db,'hba':str(hba),'rules':rules}))
        hba.write_bytes(''.join(rules).encode()+hba.read_bytes());sql('postgres','SELECT pg_reload_conf()')
        sql('postgres',f'REVOKE ALL ON DATABASE {db} FROM PUBLIC; GRANT CONNECT ON DATABASE {db} TO {role};')
        run(['runuser','-u','postgres','--','pg_restore','--no-owner','--no-privileges','--exit-on-error','-d',db],plain)
        sql(db,f'GRANT USAGE ON SCHEMA clubunio TO {role}; GRANT SELECT,INSERT,UPDATE,DELETE ON ALL TABLES IN SCHEMA clubunio TO {role}; GRANT USAGE,SELECT ON ALL SEQUENCES IN SCHEMA clubunio TO {role};')
    else:
        proof=json.loads((home/'copy-proof.json').read_text());assert proof['native_checks']>=15 and proof['rolled_back']
        db=target
        # A fresh encrypted backup immediately before the live additive DDL.
        dump=run(['runuser','-u','postgres','--','pg_dump','-Fc','--lock-wait-timeout=10s',target])
        run(['openssl','enc','-aes-256-cbc','-salt','-pbkdf2','-iter','200000','-pass','file:/root/clubunio-backups/master.key','-out',str(home/'database-live-before.dump.enc')],dump)
    ddl=m['ddl'];assert ddl.count('CREATE TABLE clubunio.')==3 and 'DROP 'not in ddl
    fingerprint="""DO $$ DECLARE t record; h text; BEGIN
FOR t IN SELECT tablename FROM pg_tables WHERE schemaname='clubunio' AND tablename NOT IN ('migrations','platform_erpnext_customers','support_erpnext_links','support_erpnext_replies') LOOP
EXECUTE format('SELECT md5(coalesce(string_agg(to_jsonb(r)::text, %L ORDER BY to_jsonb(r)::text), %L)) FROM clubunio.%I r','','',t.tablename) INTO h;
INSERT INTO owner_before VALUES(t.tablename,h); END LOOP; END $$;"""
    verify="""DO $$ DECLARE t record; h text; BEGIN FOR t IN SELECT * FROM owner_before LOOP
EXECUTE format('SELECT md5(coalesce(string_agg(to_jsonb(r)::text, %L ORDER BY to_jsonb(r)::text), %L)) FROM clubunio.%I r','','',t.table_name) INTO h;
IF h IS DISTINCT FROM t.digest THEN RAISE EXCEPTION 'Existing data changed'; END IF; END LOOP; END $$;"""
    q=f"BEGIN ISOLATION LEVEL REPEATABLE READ; SET LOCAL lock_timeout='10s'; DO $$ BEGIN IF current_database()<>'{db}' THEN RAISE EXCEPTION 'Wrong target'; END IF; END $$; CREATE TEMP TABLE owner_before(table_name text,digest text)ON COMMIT DROP;\n"+fingerprint+'\n'+ddl+f"\nINSERT INTO clubunio.migrations(migration,batch)SELECT '{MIGRATION}',coalesce(max(batch),0)+1 FROM clubunio.migrations; GRANT SELECT,INSERT,UPDATE ON clubunio.platform_erpnext_customers,clubunio.support_erpnext_links,clubunio.support_erpnext_replies TO {role}; GRANT USAGE,SELECT ON SEQUENCE clubunio.support_erpnext_replies_id_seq TO {role};\n"+verify+"\nSELECT json_build_object('preservation_checks',count(*),'schema_applied',true)FROM owner_before; COMMIT;"
    result=json.loads(sql(db,q));result.update(target=env,database=db,backup_decrypt_verified=mode=='prepare',mode=mode)
    (home/(mode+'-proof.json')).write_text(json.dumps(result,indent=2));print(json.dumps(result))

if __name__=='__main__':main()

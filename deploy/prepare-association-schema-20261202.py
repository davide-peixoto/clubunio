"""Encrypted backup + isolated restore + transactional additive DDL on an exact ClubUnio DB."""
import hashlib,json,os,socket,subprocess,sys,time
from pathlib import Path

def main():
    assert os.geteuid()==0 and socket.getfqdn()=='vps.clubunio.com'
    assert len(sys.argv)==2 and sys.argv[1] in ['dev','stage','prod']
    env=sys.argv[1];database='clubunio_'+env;os.umask(0o077)
    home=Path('/root/clubunio-releases/association-schema-'+env+'-'+str(time.time_ns()));home.mkdir(mode=0o700)
    def run(args,data=None):
        p=subprocess.run(args,input=data,capture_output=True)
        if p.returncode:
            (home/'private-error.log').write_bytes(p.stdout+p.stderr)
            raise RuntimeError('Schema preparation failed; private diagnostic retained')
        return p.stdout
    def sql(db,text):return run(['runuser','-u','postgres','--','psql','-X','-At','-v','ON_ERROR_STOP=1','-d',db],text.encode()).decode().strip()
    assert sql(database,'select current_database()')==database
    migration='2026_12_02_000001_add_member_association_identifiers'
    assert sql(database,"select count(*) from clubunio.migrations where migration='"+migration+"'")=='0'
    key='/root/clubunio-backups/master.key';assert Path(key).is_file() and not Path(key).is_symlink()
    dump=run(['runuser','-u','postgres','--','pg_dump','-Fc','--lock-wait-timeout=10s',database]);cipher=home/'database.dump.enc'
    run(['openssl','enc','-aes-256-cbc','-salt','-pbkdf2','-iter','200000','-pass','file:'+key,'-out',str(cipher)],dump)
    decoded=run(['openssl','enc','-d','-aes-256-cbc','-pbkdf2','-iter','200000','-pass','file:'+key,'-in',str(cipher)])
    assert hashlib.sha256(decoded).digest()==hashlib.sha256(dump).digest()
    restore='clubunio_association_'+env+'_20261202_test'
    assert sql('postgres',"select count(*) from pg_database where datname='"+restore+"'")=='0'
    run(['runuser','-u','postgres','--','createdb','-T','template0',restore])
    ddl="""ALTER TABLE clubunio.members ADD COLUMN sfv_person_id varchar(30), ADD COLUMN js_number varchar(30);
ALTER TABLE clubunio.members ADD CONSTRAINT members_sfv_person_id_digits CHECK (sfv_person_id IS NULL OR sfv_person_id ~ '^[0-9]{1,30}$'), ADD CONSTRAINT members_js_number_digits CHECK (js_number IS NULL OR js_number ~ '^[0-9]{1,30}$');
CREATE UNIQUE INDEX members_tenant_sfv_person_unique ON clubunio.members(tenant_id,sfv_person_id) WHERE sfv_person_id IS NOT NULL;
INSERT INTO clubunio.migrations(migration,batch) SELECT '"""+migration+"""',COALESCE(MAX(batch),0)+1 FROM clubunio.migrations;"""
    try:
        sql('postgres','REVOKE ALL ON DATABASE '+restore+' FROM PUBLIC')
        run(['runuser','-u','postgres','--','pg_restore','--no-owner','--no-privileges','--exit-on-error','-d',restore],decoded)
        assert sql(restore,'select count(*) from clubunio.members')==sql(database,'select count(*) from clubunio.members')
        sql(restore,'BEGIN;'+ddl+'ROLLBACK;')
        assert sql(restore,"select count(*) from information_schema.columns where table_schema='clubunio' and table_name='members' and column_name in ('sfv_person_id','js_number')")=='0'
    finally:run(['runuser','-u','postgres','--','dropdb',restore])
    sql(database,'BEGIN;SET LOCAL lock_timeout=\'10s\';'+ddl+'COMMIT;')
    assert sql(database,"select count(*) from information_schema.columns where table_schema='clubunio' and table_name='members' and column_name in ('sfv_person_id','js_number')")=='2'
    result={'target':env,'backup':str(home),'restore_verified':True,'ddl_rollback_rehearsed':True,'columns_added':2,'data_imported':False}
    (home/'complete.json').write_text(json.dumps(result,indent=2));print(json.dumps(result))

if __name__=='__main__':main()

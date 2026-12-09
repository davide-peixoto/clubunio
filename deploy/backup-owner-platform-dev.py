"""Private DEV-only encrypted backup, full restore rehearsal and owner DDL dry run."""
import hashlib
import json
import os
from pathlib import Path
import socket
import subprocess

HOME = Path('/root/clubunio-releases/owner-platform-dev-20261201')
DATABASE = 'clubunio_dev'
RESTORE = 'owner_restore_dev_20261201'
KEY = Path('/root/clubunio-backups/master.key')

def run(args, data=None):
    result=subprocess.run(args,input=data,capture_output=True)
    if result.returncode:
        with (HOME/'private-errors.log').open('ab') as log: log.write(result.stdout+result.stderr+b'\n')
        raise RuntimeError('Private DEV operation failed: '+Path(args[0]).name)
    return result.stdout

def sql(database, statement):
    return run(['runuser','-u','postgres','--','psql','-X','-At','-v','ON_ERROR_STOP=1','-d',database],statement.encode()).decode().strip()

def main():
    assert os.geteuid()==0 and socket.getfqdn()=='vps.clubunio.com'
    os.umask(0o077)
    HOME.mkdir(parents=True,exist_ok=True,mode=0o700)
    assert KEY.is_file() and not KEY.is_symlink()
    assert sql(DATABASE,'select current_database()')==DATABASE
    if (HOME/'backup-verified.json').exists(): raise RuntimeError('Existing backup; review instead of replacing evidence')
    cipher=HOME/'database.dump.enc'
    assert not cipher.exists()
    dump=run(['runuser','-u','postgres','--','pg_dump','-Fc','--lock-wait-timeout=10s',DATABASE])
    run(['openssl','enc','-aes-256-cbc','-salt','-pbkdf2','-iter','200000','-pass','file:'+str(KEY),'-out',str(cipher)],dump)
    decoded=run(['openssl','enc','-d','-aes-256-cbc','-pbkdf2','-iter','200000','-pass','file:'+str(KEY),'-in',str(cipher)])
    assert hashlib.sha256(dump).digest()==hashlib.sha256(decoded).digest()
    run(['pg_restore','--file=/dev/null'],decoded)
    assert sql('postgres',"SELECT count(*) FROM pg_database WHERE datname='"+RESTORE+"'")=='0'
    run(['runuser','-u','postgres','--','createdb','-T','template0',RESTORE])
    try:
        sql('postgres','REVOKE ALL ON DATABASE '+RESTORE+' FROM PUBLIC;')
        run(['runuser','-u','postgres','--','pg_restore','--no-owner','--no-privileges','--exit-on-error','-d',RESTORE],decoded)
        table_count=int(sql(RESTORE,"SELECT count(*) FROM information_schema.tables WHERE table_schema='clubunio'"))
        assert table_count>100
        # Rehearse identical DDL in the private restored database, retaining exact
        # database guard by setting only that fixed literal to this throwaway name.
        statement=(HOME/'migration.sql').read_text()
        assert "current_database()<>'clubunio_dev'" in statement
        rehearsal=statement.replace("current_database()<>'clubunio_dev'","current_database()<>'"+RESTORE+"'")
        sql(RESTORE,rehearsal)
        assert sql(RESTORE,"SELECT count(*) FROM clubunio.migrations WHERE migration LIKE '2026_12_01_030%'")=='5'
    finally:
        assert RESTORE=='owner_restore_dev_20261201'
        run(['runuser','-u','postgres','--','dropdb',RESTORE])
    # Also prove the exact live DDL rolls back before applying anything to DEV.
    statement=(HOME/'migration.sql').read_text()
    assert statement.rstrip().endswith('COMMIT;')
    sql(DATABASE,statement.rstrip()[:-len('COMMIT;')]+'ROLLBACK;\n')
    assert sql(DATABASE,"SELECT to_regclass('clubunio.owner_support_sessions') IS NULL")=='t'
    report={'database':DATABASE,'cipher_sha256':hashlib.sha256(cipher.read_bytes()).hexdigest(),
        'decode_verified':True,'restore_verified':True,'restored_tables':table_count,
        'restored_migrations_applied':5,'live_ddl_rollback_verified':True}
    (HOME/'backup-verified.json').write_text(json.dumps(report,indent=2))
    print(json.dumps(report))

if __name__=='__main__': main()

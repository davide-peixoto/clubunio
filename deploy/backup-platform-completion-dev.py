"""Encrypted full DEV backup, throwaway restore and rollback-only rehearsal of two exact migrations."""
import hashlib
import json
import os
from pathlib import Path
import socket
import subprocess

HOME=Path('/root/clubunio-releases/platform-completion-dev-20261201')
DATABASE='clubunio_dev'
RESTORE='platform_completion_restore_20261201'
KEY=Path('/root/clubunio-backups/master.key')

def run(args,data=None):
    result=subprocess.run(args,input=data,capture_output=True)
    if result.returncode:
        with (HOME/'private-errors.log').open('ab') as log: log.write(result.stdout+result.stderr+b'\n')
        raise RuntimeError('Private DEV backup command failed: '+Path(args[0]).name)
    return result.stdout

def sql(database,statement):
    return run(['runuser','-u','postgres','--','psql','-X','-At','-v','ON_ERROR_STOP=1','-d',database],statement.encode()).decode().strip()

def main():
    assert os.geteuid()==0 and socket.getfqdn()=='vps.clubunio.com'
    os.umask(0o077);HOME.mkdir(parents=True,exist_ok=True,mode=0o700)
    assert KEY.is_file() and not KEY.is_symlink()
    assert sql(DATABASE,'SELECT current_database()')==DATABASE
    assert not (HOME/'backup-verified.json').exists()
    cipher=HOME/'database.dump.enc';assert not cipher.exists()
    dump=run(['runuser','-u','postgres','--','pg_dump','-Fc','--lock-wait-timeout=10s',DATABASE])
    run(['openssl','enc','-aes-256-cbc','-salt','-pbkdf2','-iter','200000','-pass','file:'+str(KEY),'-out',str(cipher)],dump)
    decoded=run(['openssl','enc','-d','-aes-256-cbc','-pbkdf2','-iter','200000','-pass','file:'+str(KEY),'-in',str(cipher)])
    assert hashlib.sha256(dump).digest()==hashlib.sha256(decoded).digest()
    run(['pg_restore','--file=/dev/null'],decoded)
    assert sql('postgres',"SELECT count(*) FROM pg_database WHERE datname='"+RESTORE+"'")=='0'
    run(['runuser','-u','postgres','--','createdb','-T','template0',RESTORE])
    statement=(HOME/'migration.sql').read_text()
    assert "current_database()<>'clubunio_dev'" in statement and statement.rstrip().endswith('COMMIT;')
    try:
        sql('postgres','REVOKE ALL ON DATABASE '+RESTORE+' FROM PUBLIC')
        run(['runuser','-u','postgres','--','pg_restore','--no-owner','--no-privileges','--exit-on-error','-d',RESTORE],decoded)
        count=int(sql(RESTORE,"SELECT count(*) FROM information_schema.tables WHERE table_schema='clubunio'"));assert count>100
        sql(RESTORE,statement.replace("current_database()<>'clubunio_dev'","current_database()<>'"+RESTORE+"'"))
        assert sql(RESTORE,"SELECT count(*) FROM clubunio.migrations WHERE migration IN ('2026_12_01_040010_platform_monitoring','2026_12_01_040020_platform_provisioning')")=='2'
        assert sql(RESTORE,"SELECT count(*) FROM information_schema.tables WHERE table_schema='clubunio' AND table_name IN ('platform_monitor_batches','platform_monitor_samples','platform_monitor_states','platform_monitor_alerts','platform_monitor_notifications','platform_domain_plans','platform_domain_jobs','platform_provider_checks')")=='8'
    finally:
        assert RESTORE=='platform_completion_restore_20261201'
        run(['runuser','-u','postgres','--','dropdb',RESTORE])
    sql(DATABASE,statement.rstrip()[:-len('COMMIT;')]+'ROLLBACK;\n')
    assert sql(DATABASE,"SELECT to_regclass('clubunio.platform_monitor_batches') IS NULL AND to_regclass('clubunio.platform_domain_plans') IS NULL")=='t'
    proof={'database':DATABASE,'cipher_sha256':hashlib.sha256(cipher.read_bytes()).hexdigest(),'decode_verified':True,'restore_verified':True,'restored_tables':count,'migrations':2,'new_tables':8,'live_ddl_rollback_verified':True}
    (HOME/'backup-verified.json').write_text(json.dumps(proof,indent=2));print(json.dumps(proof))

if __name__=='__main__':main()

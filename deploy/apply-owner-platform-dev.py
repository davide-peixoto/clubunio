"""Apply only the five rehearsed Owner migrations to the exact DEV database."""
import hashlib
import json
import os
from pathlib import Path
import socket
import subprocess

HOME=Path('/root/clubunio-releases/owner-platform-dev-20261201')

def sql(statement):
    result=subprocess.run(['runuser','-u','postgres','--','psql','-X','-At','-v','ON_ERROR_STOP=1','-d','clubunio_dev'],input=statement.encode(),capture_output=True)
    if result.returncode:
        with (HOME/'private-errors.log').open('ab') as log: log.write(result.stdout+result.stderr+b'\n')
        raise RuntimeError('DEV owner migration failed; inspect private log')
    return result.stdout.decode().strip()

def rights():
    result={}
    for name in ['tenant_accounts','platform_admins','access_profiles','access_profile_permissions','account_access_profiles']:
        exists=sql("SELECT to_regclass('clubunio."+name+"') IS NOT NULL")=='t'
        result[name]=sql("SELECT md5(coalesce(jsonb_agg(value ORDER BY value::text)::text,'[]')) FROM (SELECT to_jsonb(t) AS value FROM clubunio."+name+' t) rows') if exists else None
    return result

def main():
    assert os.geteuid()==0 and socket.getfqdn()=='vps.clubunio.com'
    os.umask(0o077)
    backup=json.loads((HOME/'backup-verified.json').read_text())
    assert backup['database']=='clubunio_dev' and backup['restore_verified'] and backup['live_ddl_rollback_verified']
    assert not (HOME/'ddl-applied.json').exists(),'Already applied; inspect instead of repeating'
    assert sql('SELECT current_database()')=='clubunio_dev'
    assert sql("SELECT count(*) FROM clubunio.migrations WHERE migration LIKE '2026_12_01_030%'")=='0'
    before=rights()
    statement=(HOME/'migration.sql').read_text()
    assert statement.startswith('BEGIN;') and statement.rstrip().endswith('COMMIT;')
    (HOME/'rights-before.json').write_text(json.dumps(before,indent=2))
    sql(statement)
    assert sql("SELECT count(*) FROM clubunio.migrations WHERE migration LIKE '2026_12_01_030%'")=='5'
    after=rights()
    assert before==after,'Business access assignments changed; investigate without resetting data'
    report={'database':'clubunio_dev','migrations':5,'backup_verified':True,'rights_unchanged':True,
        'sql_sha256':hashlib.sha256(statement.encode()).hexdigest(),
        'audit_actor_rows':int(sql('SELECT count(*) FROM clubunio.tenant_audit_actors')),
        'attribution_fks':int(sql("SELECT count(*) FROM pg_constraint WHERE contype='f' AND confrelid='clubunio.tenant_audit_actors'::regclass"))}
    (HOME/'ddl-applied.json').write_text(json.dumps(report,indent=2))
    print(json.dumps(report))

if __name__=='__main__': main()

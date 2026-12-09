"""DEV-only encrypted backup, restored rehearsal and exact additive integration DDL."""
import hashlib
import json
import os
from pathlib import Path
import socket
import subprocess
import sys

HOME=Path('/root/clubunio-releases/integration-platform-dev-20261206')
KEY=Path('/root/clubunio-backups/master.key')
DATABASE='clubunio_dev'
RESTORE='integration_platform_restore_20261206'
MIGRATION='2026_12_06_010000_integration_platform'
DDL="""BEGIN;
SET LOCAL lock_timeout='10s';
SET LOCAL statement_timeout='60s';
DO $$ BEGIN IF current_database()<>'clubunio_dev' THEN RAISE EXCEPTION 'WRONG_DATABASE'; END IF; END $$;
CREATE TABLE clubunio.integration_connections (
 id bigserial PRIMARY KEY,
 tenant_id bigint NOT NULL REFERENCES clubunio.tenants(id),
 provider varchar(32) NOT NULL,
 mode varchar(24) NOT NULL DEFAULT 'simulation',
 status varchar(24) NOT NULL DEFAULT 'disabled',
 revision integer NOT NULL DEFAULT 1,
 settings json NULL, credentials text NULL,
 updated_by bigint NOT NULL REFERENCES clubunio.accounts(id),
 created_at timestamp(0) NULL, updated_at timestamp(0) NULL,
 UNIQUE(tenant_id,provider,mode)
);
ALTER TABLE clubunio.integration_connections OWNER TO userunio;
REVOKE ALL ON clubunio.integration_connections FROM PUBLIC;
GRANT SELECT,INSERT,UPDATE ON clubunio.integration_connections TO clubunio_dev_app;
GRANT USAGE,SELECT ON SEQUENCE clubunio.integration_connections_id_seq TO clubunio_dev_app;
INSERT INTO clubunio.migrations(migration,batch)
 SELECT '2026_12_06_010000_integration_platform',COALESCE(MAX(batch),0)+1 FROM clubunio.migrations;
CREATE TABLE clubunio.integration_payment_attempts (
 id bigserial PRIMARY KEY,
 tenant_id bigint NOT NULL REFERENCES clubunio.tenants(id),
 connection_id bigint NOT NULL REFERENCES clubunio.integration_connections(id),
 invoice_id bigint NOT NULL,
 reference varchar(100) NOT NULL,
 amount_minor bigint NOT NULL,
 currency varchar(3) NOT NULL,
 provider varchar(32) NOT NULL,
 status varchar(24) NOT NULL DEFAULT 'simulated_pending',
 created_at timestamp(0) NULL, updated_at timestamp(0) NULL,
 CONSTRAINT integration_payment_attempt_ref_unique UNIQUE(tenant_id,connection_id,reference)
);
ALTER TABLE clubunio.integration_payment_attempts OWNER TO userunio;
REVOKE ALL ON clubunio.integration_payment_attempts FROM PUBLIC;
GRANT SELECT,INSERT ON clubunio.integration_payment_attempts TO clubunio_dev_app;
GRANT USAGE,SELECT ON SEQUENCE clubunio.integration_payment_attempts_id_seq TO clubunio_dev_app;
INSERT INTO clubunio.migrations(migration,batch)
 SELECT '2026_12_06_010010_integration_payment_attempts',COALESCE(MAX(batch),0)+1 FROM clubunio.migrations;
COMMIT;
"""

def run(args,data=None):
 result=subprocess.run(args,input=data,capture_output=True)
 if result.returncode:
  with (HOME/'private-errors.log').open('ab') as log:log.write(result.stdout+result.stderr+b'\n')
  raise RuntimeError('DEV database command failed: '+Path(args[0]).name)
 return result.stdout

def sql(database,statement):
 return run(['runuser','-u','postgres','--','psql','-X','-At','-v','ON_ERROR_STOP=1','-d',database],statement.encode()).decode().strip()

def main():
 assert os.geteuid()==0 and socket.getfqdn()=='vps.clubunio.com'
 assert sys.argv[1] in ['prepare','apply']
 os.umask(0o077);HOME.mkdir(parents=True,exist_ok=True,mode=0o700)
 digest=hashlib.sha256(DDL.encode()).hexdigest()
 if sys.argv[1]=='apply':
  proof=json.loads((HOME/'backup-verified.json').read_text())
  assert proof['restore_verified'] and proof['rollback_verified'] and proof['ddl_sha256']==digest
  assert not (HOME/'ddl-applied.json').exists()
  sql(DATABASE,DDL)
  result={'database':DATABASE,'migration':MIGRATION,'migrations':2,'ddl_sha256':digest,'backup_verified':True}
  (HOME/'ddl-applied.json').write_text(json.dumps(result,indent=2));print(json.dumps(result));return
 assert KEY.is_file() and not KEY.is_symlink()
 assert not (HOME/'backup-verified.json').exists()
 assert sql(DATABASE,'SELECT current_database()')==DATABASE
 assert sql(DATABASE,"SELECT to_regclass('clubunio.integration_connections') IS NULL")=='t'
 cipher=HOME/'database.dump.enc';assert not cipher.exists()
 dump=run(['runuser','-u','postgres','--','pg_dump','-Fc','--lock-wait-timeout=10s',DATABASE])
 run(['openssl','enc','-aes-256-cbc','-salt','-pbkdf2','-iter','200000','-pass','file:'+str(KEY),'-out',str(cipher)],dump)
 decoded=run(['openssl','enc','-d','-aes-256-cbc','-pbkdf2','-iter','200000','-pass','file:'+str(KEY),'-in',str(cipher)])
 assert hashlib.sha256(dump).digest()==hashlib.sha256(decoded).digest()
 run(['pg_restore','--file=/dev/null'],decoded)
 assert sql('postgres',"SELECT count(*) FROM pg_database WHERE datname='"+RESTORE+"'")=='0'
 run(['runuser','-u','postgres','--','createdb','-T','template0',RESTORE])
 try:
  sql('postgres','REVOKE ALL ON DATABASE '+RESTORE+' FROM PUBLIC')
  run(['runuser','-u','postgres','--','pg_restore','--no-owner','--no-privileges','--exit-on-error','-d',RESTORE],decoded)
  count=int(sql(RESTORE,"SELECT count(*) FROM information_schema.tables WHERE table_schema='clubunio'"));assert count>100
  sql(RESTORE,DDL.replace("current_database()<>'clubunio_dev'","current_database()<>'"+RESTORE+"'"))
  assert sql(RESTORE,"SELECT count(*) FROM clubunio.integration_connections")=='0'
  assert sql(RESTORE,"SELECT count(*) FROM clubunio.integration_payment_attempts")=='0'
  assert sql(RESTORE,"SELECT count(*) FROM clubunio.migrations WHERE migration='2026_12_06_010010_integration_payment_attempts'")=='1'
  assert sql(RESTORE,"SELECT count(*) FROM clubunio.migrations WHERE migration='"+MIGRATION+"'")=='1'
 finally:
  assert RESTORE=='integration_platform_restore_20261206';run(['runuser','-u','postgres','--','dropdb',RESTORE])
 sql(DATABASE,DDL.rsplit('COMMIT;',1)[0]+'ROLLBACK;')
 assert sql(DATABASE,"SELECT to_regclass('clubunio.integration_connections') IS NULL")=='t'
 proof={'database':DATABASE,'restore_verified':True,'rollback_verified':True,'restored_tables':count,'ddl_sha256':digest,'cipher_sha256':hashlib.sha256(cipher.read_bytes()).hexdigest()}
 (HOME/'backup-verified.json').write_text(json.dumps(proof,indent=2));print(json.dumps(proof))

if __name__=='__main__':main()

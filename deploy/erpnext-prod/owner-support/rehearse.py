#!/usr/bin/env python3
"""Encrypted PROD backup, exact DDL on a fresh isolated PostgreSQL clone and native PHP checks."""
import base64,hashlib,json,os
from pathlib import Path
import subprocess,uuid

APP=Path('/home/runcloud/webapps/ClubUnioProd');PHP='/RunCloud/Packages/php83rc/bin/php'
def main():
 assert os.geteuid()==0;os.umask(0o077);home=Path(__file__).resolve().parent
 log=(home/'rehearsal-private.log').open('ab')
 def run(args,data=None):
  p=subprocess.run(args,input=data,capture_output=True,timeout=600)
  if p.returncode:log.write(p.stdout+p.stderr);log.flush();raise RuntimeError('Owner rehearsal failed: '+args[0])
  return p.stdout
 def sql(db,q):return run(['runuser','-u','postgres','--','psql','-X','-qAt','-v','ON_ERROR_STOP=1','-d',db],q.encode()).decode().strip()
 payload=json.loads((home/'payload.json').read_text());files=home/'files';files.mkdir(exist_ok=True)
 for name,data in payload['files'].items():
  p=files/name;p.parent.mkdir(parents=True,exist_ok=True);p.write_bytes(base64.b64decode(data))
  if name.endswith('.php'):run([PHP,'-l',str(p)])
 dump=run(['runuser','-u','postgres','--','pg_dump','-Fc','--lock-wait-timeout=10s','clubunio_prod'])
 encrypted=home/'prod-before.dump.enc'
 run(['openssl','enc','-aes-256-cbc','-salt','-pbkdf2','-iter','200000','-pass','file:/root/clubunio-backups/master.key','-out',str(encrypted)],dump)
 plain=run(['openssl','enc','-d','-aes-256-cbc','-pbkdf2','-iter','200000','-pass','file:/root/clubunio-backups/master.key','-in',str(encrypted)])
 assert hashlib.sha256(plain).digest()==hashlib.sha256(dump).digest()
 database='clubunio_owner_qa_'+uuid.uuid4().hex[:12]
 run(['runuser','-u','postgres','--','createdb','-T','template0',database])
 hba=Path(sql('postgres','SHOW hba_file'))
 rule=f'host {database} clubunio_prod_app 127.0.0.1/32 scram-sha-256 # owner-support-isolated-qa\n'
 hba.write_bytes(rule.encode()+hba.read_bytes());sql('postgres','SELECT pg_reload_conf()')
 try:
  sql('postgres','REVOKE ALL ON DATABASE '+database+' FROM PUBLIC; GRANT CONNECT ON DATABASE '+database+' TO clubunio_prod_app;')
  run(['runuser','-u','postgres','--','pg_restore','--no-owner','--no-privileges','--exit-on-error','-d',database],plain)
  ddl=(home/'migration-live.sql').read_text();assert "current_database()<>'clubunio_prod'"in ddl
  sql(database,ddl.replace('clubunio_prod',database))
  sql(database,'GRANT USAGE ON SCHEMA clubunio TO clubunio_prod_app; GRANT SELECT,INSERT,UPDATE,DELETE ON ALL TABLES IN SCHEMA clubunio TO clubunio_prod_app; GRANT USAGE,SELECT ON ALL SEQUENCES IN SCHEMA clubunio TO clubunio_prod_app;')
  result=json.loads(run([PHP,str(home/'native-app-qa.php'),str(APP),str(home),database]))
  assert result['rolled_back']and result['native_checks']>=10
  assert sql(database,'SELECT count(*) FROM clubunio.support_erpnext_links')=='0'
 finally:
  current=hba.read_bytes();assert current.count(rule.encode())==1
  hba.write_bytes(current.replace(rule.encode(),b''));sql('postgres','SELECT pg_reload_conf()')
  run(['runuser','-u','postgres','--','dropdb',database])
 result.update(backup_decrypt_verified=True,temporary_database_removed=True,ddl_sha256=hashlib.sha256((home/'migration-live.sql').read_bytes()).hexdigest())
 (home/'app-copy-proof.json').write_text(json.dumps(result,indent=2));print(json.dumps(result))
if __name__=='__main__':main()

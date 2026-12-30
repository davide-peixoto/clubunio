#!/usr/bin/env python3
"""Sealed PROD release command. Execute exclusively through the SVS release gate."""
import base64,hashlib,json,os,re,subprocess
from pathlib import Path

APP=Path('/home/runcloud/webapps/ClubUnioProd')
PHP='/RunCloud/Packages/php83rc/bin/php'
GATE='/root/clubunio-svs-production/release-gate/prod-release-svs-gate.py'

def current_credentials():
    # Keep the deployed values on the owner host. Never pass them as CLI arguments.
    env = Path('/home/runcloud/webapps/ClubUnioProd/.env')
    values = {}
    for line in env.read_text().splitlines():
        key, sep, val = line.partition('=')
        if sep and key in ('CLUBUNIO_OWNER_ERPNEXT_API_KEY', 'CLUBUNIO_OWNER_ERPNEXT_API_SECRET'):
            field = key.removeprefix('CLUBUNIO_OWNER_ERPNEXT_').lower()
            if field in values:
                raise ValueError("Duplicate owner credential")
            val = val.strip()
            if len(val) >= 2 and val[0] in ("'", '"') and val[-1] == val[0]:
                val = val[1:-1]
            values[field] = val
    return values


def main():
 assert os.geteuid()==0;os.umask(0o077);home=Path(__file__).resolve().parent
 command=['/usr/bin/python3',str(Path(__file__).resolve())]
 subprocess.run(['/usr/bin/python3',GATE,'authorize','--ticket',os.environ['CLUBUNIO_SVS_RELEASE_TICKET'],'--command-json',json.dumps(command)],check=True,capture_output=True)
 log=(home/'apply-private.log').open('ab')
 def run(args,data=None,timeout=180):
  p=subprocess.run(args,input=data,capture_output=True,timeout=timeout)
  if p.returncode:log.write(p.stdout+p.stderr);log.flush();raise RuntimeError('Owner release command failed: '+args[0])
  return p.stdout
 payload=json.loads((home/'payload.json').read_text())
 assert json.loads((home/'copy-proof.json').read_text())['financial_api_denied']
 proof=json.loads((home/'app-copy-proof.json').read_text());assert proof['native_checks']>=15 and proof['ddl_sha256']==hashlib.sha256((home/'migration-live.sql').read_bytes()).hexdigest()
 for name,digest in payload['before'].items():
  p=APP/name;assert (hashlib.sha256(p.read_bytes()).hexdigest()if p.exists()else None)==digest,'Native source changed: '+name
 for name in payload['files']:
  if name.endswith('.php'):run([PHP,'-l',str(home/'files'/name)])
 # Private backups retain content, owners, modes and named ACLs.
 names=[n for n in payload['before']if(APP/n).exists()]+['.env','bootstrap/cache']
 run(['tar','--acls','--xattrs','-czf',str(home/'native-before.tar.gz'),'-C',str(APP),*names])
 run(['python3','/opt/clubunio-erpnext-prod/backup.py'],timeout=600)
 code="""import json,os,sys,frappe
p=json.load(sys.stdin);os.chdir('/home/frappe/frappe-bench/sites');frappe.init(site='erp.clubunio.com',sites_path='.');frappe.connect();frappe.set_user('Administrator')
exec(p['source']);result=configure(p['copy'],p['supplied']);frappe.destroy();print('OWNER_PRIVATE_RESULT='+json.dumps(result))
"""
 data=json.dumps({'source':(home/'configure.py').read_text(),'copy':json.loads((home/'translations.json').read_text()),'supplied':current_credentials()}).encode()
 out=run(['docker','exec','-i','clubunio-erp-prod-backend-1','/home/frappe/frappe-bench/env/bin/python','-c',code],data)
 credentials=json.loads(next(line.split('=',1)[1]for line in out.decode().splitlines()if line.startswith('OWNER_PRIVATE_RESULT=')))
 assert credentials['support_only'] and not credentials['financial_permissions']
 (home/'credentials.private.json').write_text(json.dumps(credentials));(home/'credentials.private.json').chmod(0o600)
 run(['runuser','-u','postgres','--','psql','-X','-q','-v','ON_ERROR_STOP=1','-d','clubunio_prod'],(home/'migration-live.sql').read_bytes())
 def replace(p,data):
  p.parent.mkdir(parents=True,exist_ok=True)
  if p.exists():
   # Overwrite the inode to preserve all ACL entries and security metadata.
   with p.open('wb')as f:f.write(data);f.flush();os.fsync(f.fileno())
  else:
   p.write_bytes(data);run(['chown','root:clubunio-prod',str(p)]);p.chmod(0o640)
 for name,data in payload['files'].items():replace(APP/name,base64.b64decode(data))
 for name in payload['removed']:
  if(APP/name).exists():(APP/name).unlink()
 values={'ENABLED':'true','ORIGIN':'https://erp.clubunio.com','NAMESPACE':'clubunio-prod','API_KEY':credentials['api_key'],'API_SECRET':credentials['api_secret'],'CUSTOMER_GROUP':'Commercial','TERRITORY':'Switzerland','TIMEZONE':'Europe/Zurich'}
 values={'CLUBUNIO_OWNER_ERPNEXT_'+k:v for k,v in values.items()};values['CLUBUNIO_OWNER_PLATFORM_ORIGIN']='https://app.clubunio.com'
 env=APP/'.env';text=env.read_text()
 for key,value in values.items():
  assert re.fullmatch(r'[A-Za-z0-9:/.@_-]+',value)
  line=key+'='+value
  text=re.sub(r'^'+key+r'=.*$',line,text,flags=re.M)if re.search(r'^'+key+'=',text,re.M)else text.rstrip()+'\n'+line+'\n'
 # Remove only obsolete Zammad configuration; its historical database rows stay intact.
 text=re.sub(r'^CLUBUNIO_(?:SUPPORT_)?ZAMMAD_[^\n]*\n?','',text,flags=re.M)
 replace(env,text.encode())
 # New source directories must be traversable by the actual PHP-FPM identity.
 for name in payload['files']:
  parent=(APP/name).parent
  while parent!=APP:
   if parent.stat().st_mode&0o077==0:run(['chown','root:clubunio-prod',str(parent)]);parent.chmod(0o750)
   parent=parent.parent
 for action in ['config:cache','route:cache','view:clear']:
  run(['runuser','-u','clubunio-prod','--',PHP,str(APP/'artisan'),action])
 commands=run(['runuser','-u','clubunio-prod','--',PHP,str(APP/'artisan'),'list','--raw'])
 assert b'clubunio:owner-erpnext-sync'in commands
 service='''[Unit]
Description=ClubUnio owner ERPNext support synchronization
After=network-online.target
[Service]
Type=oneshot
User=clubunio-prod
Group=clubunio-prod
WorkingDirectory=/home/runcloud/webapps/ClubUnioProd
ExecStart=/RunCloud/Packages/php83rc/bin/php /home/runcloud/webapps/ClubUnioProd/artisan clubunio:owner-erpnext-sync --limit=10
TimeoutStartSec=280
UMask=0077
NoNewPrivileges=true
PrivateTmp=true
ProtectSystem=strict
ProtectHome=read-only
ReadWritePaths=/home/runcloud/webapps/ClubUnioProd/storage
'''
 timer='''[Unit]
Description=Poll explicitly linked owner support tickets
[Timer]
OnBootSec=90
OnUnitActiveSec=60
RandomizedDelaySec=5
[Install]
WantedBy=timers.target
'''
 for suffix,value in [('service',service),('timer',timer)]:
  p=Path('/etc/systemd/system/clubunio-owner-erpnext.'+suffix);p.write_text(value);p.chmod(0o644)
 run(['systemctl','daemon-reload']);run(['systemctl','enable','--now','clubunio-owner-erpnext.timer']);run(['systemctl','start','clubunio-owner-erpnext.service'])
 run(['systemctl','reload','php83rc-fpm'])
 status=run(['curl','--fail','--silent','--output','/dev/null','--write-out','%{http_code}','https://app.clubunio.com/up']).decode();assert status=='200'
 result={'deployed':True,'https_up':200,'runtime_files':len(payload['files']),'zammad_runtime_files_removed':len(payload['removed']),'worker_active':True,'financial_automation':False}
 (home/'deployment-proof.json').write_text(json.dumps(result,indent=2));print(json.dumps(result))
if __name__=='__main__':main()

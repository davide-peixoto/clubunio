#!/usr/bin/env python3
"""Read-only live acceptance and worker/HTTPS checks; never prints credentials."""
import json,os,subprocess
from pathlib import Path
assert os.geteuid()==0
home=Path(__file__).resolve().parent
result=subprocess.run(['runuser','-u','clubunio-prod','--','/RunCloud/Packages/php83rc/bin/php'],input=(home/'live-check.php').read_bytes(),capture_output=True,timeout=120)
if result.returncode:
 (home/'live-check-private.log').write_bytes(result.stdout+result.stderr)
 raise RuntimeError('Native acceptance failed; inspect private log')
proof=json.loads(result.stdout)
assert proof['api_read_checks']==4 and all(n==0 for n in proof['tables'].values())
proof['worker_enabled']=subprocess.check_output(['systemctl','is-enabled','clubunio-owner-erpnext.timer']).decode().strip()=='enabled'
proof['worker_active']=subprocess.check_output(['systemctl','is-active','clubunio-owner-erpnext.timer']).decode().strip()=='active'
assert proof['worker_active']and proof['worker_enabled']
proof['worker_last_result']=subprocess.check_output(['systemctl','show','clubunio-owner-erpnext.service','--property=Result','--value']).decode().strip();assert proof['worker_last_result']=='success'
proof['https_status']={url:int(subprocess.check_output(['curl','--silent','--output','/dev/null','--write-out','%{http_code}',url]))for url in ['https://app.clubunio.com/up','https://erp.clubunio.com/login']}
assert all(n==200 for n in proof['https_status'].values())
os.umask(0o077);(home/'live-check-proof.json').write_text(json.dumps(proof,indent=2));print(json.dumps(proof))

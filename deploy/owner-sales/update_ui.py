"""Sealed additive UI correction; preserve existing cases, mail and business data."""
import json,os,subprocess
from pathlib import Path
from host import native

home=Path(__file__).resolve().parent
gate='/root/clubunio-svs-production/release-gate/prod-release-svs-gate.py'
subprocess.run(['python3',gate,'authorize','--ticket',os.environ['CLUBUNIO_SVS_RELEASE_TICKET'],
 '--command-json',json.dumps(['/usr/bin/python3',str(Path(__file__).resolve())])],check=True,capture_output=True)
proof=json.loads((home/'native-proof.json').read_text())
assert proof['native_erp'] and proof['existing_data_preserved'] and proof['positive_customer_order_confirmation'] and proof['real_smtp_calls']==0
import hashlib,time
assert 0<=time.time()-(home/'native-proof.json').stat().st_mtime<3600
for name,digest in proof['source_hashes'].items():
 assert hashlib.sha256((home/name).read_bytes()).hexdigest()==digest,'Tested source changed'
before=native(home,'before')
result=native(home,'setup')
repeat=native(home,'setup');assert repeat['created']==0
preserved=native(home,'after',before)
subprocess.run(['systemctl','start','clubunio-owner-sales.service'],check=True,capture_output=True)
health=json.loads(Path('/var/lib/clubunio-owner-sales/health.json').read_text())
assert health['healthy'] and not health['counters']['sent']
subprocess.run(['systemctl','start','clubunio-erpnext-backup.service'],check=True,capture_output=True)
(home/'updated-ui.json').write_text(json.dumps(dict(updated=True,configuration=result,repeat=repeat,preservation=preserved,health=health),indent=2))
print('Owner sales UI updated; business data preserved; no delivery')

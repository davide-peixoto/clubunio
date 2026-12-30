#!/usr/bin/env python3
"""Sealed Swiss extension release; only the dedicated ERP stack is changed."""
import hashlib
import json
import os
from pathlib import Path
import subprocess
import time
import urllib.request

ROOT=Path('/opt/clubunio-erpnext-prod')
GATE='/root/clubunio-svs-production/release-gate/prod-release-svs-gate.py'
IMAGE='clubunio-local/frappe-swiss:16.69.1-301226'
SERVICES=['configurator','backend','frontend','websocket','queue-short','queue-long','scheduler']

def main():
    assert os.geteuid()==0;os.umask(0o077)
    home=Path(__file__).resolve().parent
    proof=json.loads((home/'copy-proof.json').read_text())
    assert proof['native_install']=='pass' and proof['repeat_migration']=='pass'
    assert proof['identities_and_business_rows_unchanged'] and proof['payment_paths_blocked']==3
    assert proof['qr_pdfs']['de']['a4'] and proof['qr_pdfs']['en']['a4']
    subprocess.run(['/usr/bin/python3',GATE,'authorize','--ticket',os.environ['CLUBUNIO_SVS_RELEASE_TICKET'],
        '--command-json',json.dumps(['/usr/bin/python3',str(Path(__file__).resolve())])],check=True,capture_output=True)
    log=(home/'deploy-private.log').open('ab')
    def run(args,data=None,timeout=900):
        p=subprocess.run(args,cwd=ROOT,input=data,capture_output=True,timeout=timeout)
        if p.returncode:log.write(p.stdout+p.stderr);log.flush();raise RuntimeError('Swiss release command failed: '+args[0])
        return p.stdout
    image_id=run(['docker','image','inspect',IMAGE,'--format','{{.Id}}']).decode().strip()
    assert image_id==proof['image_id']
    compose=json.loads((ROOT/'compose-command.json').read_text())
    lock_path=ROOT/'images.lock.json';old=lock_path.read_bytes();lock=json.loads(old)
    assert all(lock['services'][s]['image'] == 'frappe/erpnext@sha256:fe348cace65fb7d28a0b774d7df57007cec03d2ab3056ffd6c9907af00fb7de6' for s in SERVICES)
    before={s:json.loads(run(['docker','inspect','clubunio-erp-prod-'+s+'-1']))[0]['Image']for s in ['db','redis-cache','redis-queue']}
    run(['/usr/bin/python3',str(ROOT/'backup.py')])
    (home/'backup-before.json').write_bytes(Path('/root/clubunio-backups/erpnext-prod/latest.json').read_bytes())
    (home/'images-before.json').write_bytes(old)
    run(compose+['exec','-T','backend','bench','--site','erp.clubunio.com','set-maintenance-mode','on'])
    run(compose+['stop','frontend','queue-short','queue-long','scheduler','websocket','backend'])
    for s in SERVICES:lock['services'][s]['image']=IMAGE;lock['services'][s]['pull_policy']='never'
    lock_path.write_text(json.dumps(lock,indent=2))
    # A one-off new-image backend uses the existing site volume and private network.
    code="""import frappe,os,sys,json,subprocess,hashlib,pathlib
p=json.load(sys.stdin);base='/home/frappe/frappe-bench/sites'
os.chdir(base);frappe.init(site='erp.clubunio.com',sites_path=base);frappe.connect()
def facts():
 out={}
 for t in ['User','Has Role','User Social Login','Social Login Key','__Auth','Company','Account','Cost Center','Fiscal Year','Address','Contact','Dynamic Link','Bank','Bank Account','Customer','Supplier','Lead','Opportunity','Quotation','Sales Invoice','Sales Invoice Item','Payment Entry','Payment Entry Reference','Bank Transaction','GL Entry','Journal Entry','Journal Entry Account']:
  rows=frappe.db.sql('SELECT * FROM `'+(t if t=='__Auth' else 'tab'+t)+'`',as_dict=True)
  if t=='Has Role':
   for row in rows:
    for field in ['name','creation','modified']:row.pop(field,None)
  out[t]=hashlib.sha256(json.dumps(sorted(json.dumps(dict(r),sort_keys=True,default=str)for r in rows)).encode()).hexdigest()
 return out
before=facts()
assert 'swiss_accounting_software' not in frappe.get_installed_apps()
frappe.destroy();os.chdir('/home/frappe/frappe-bench')
pathlib.Path('sites/apps.txt').write_text('frappe'+chr(10)+'erpnext'+chr(10)+'swiss_accounting_software'+chr(10))
for args in [['install-app','swiss_accounting_software'],['migrate']]:
 r=subprocess.run(['bench','--site','erp.clubunio.com']+args,capture_output=True)
 if r.returncode:sys.stderr.buffer.write(r.stdout+r.stderr);raise RuntimeError('Native installation/migration failed')
os.chdir(base);frappe.init(site='erp.clubunio.com',sites_path=base);frappe.connect();frappe.set_user('Administrator')
assert facts()==before,'Identity or business rows changed'
exec(p['validation']);result=validate(render_pdf=False);frappe.destroy()
print('CLUBUNIO_LIVE_RESULT='+json.dumps(result))
"""
    payload=json.dumps({'validation':(home/'validate.py').read_text()}).encode()
    output=run(compose+['run','--rm','--no-deps','-T','backend','/home/frappe/frappe-bench/env/bin/python','-c',code],payload)
    result=json.loads(next(line.split('=',1)[1]for line in output.decode().splitlines()if line.startswith('CLUBUNIO_LIVE_RESULT=')))
    run(compose+['up','-d','--no-deps','configurator'])
    run(compose+['up','-d','backend','websocket','queue-short','queue-long','scheduler','frontend'])
    for s in SERVICES:
        current=json.loads(run(['docker','inspect','clubunio-erp-prod-'+s+'-1']))[0]
        assert current['Image']==image_id,s
    for s,expected in before.items():
        assert json.loads(run(['docker','inspect','clubunio-erp-prod-'+s+'-1']))[0]['Image']==expected,s
    run(compose+['exec','-T','backend','bench','--site','erp.clubunio.com','set-maintenance-mode','off'])
    for i in range(60):
        try:
            with urllib.request.urlopen('https://erp.clubunio.com/login',timeout=5)as response:
                if response.status==200:break
        except Exception:pass
        time.sleep(1)
    else:raise RuntimeError('ERP HTTPS did not become ready')
    run(['/usr/bin/python3',str(home/'check-sso.py')])
    run(['/usr/bin/python3',str(ROOT/'backup.py')])
    (home/'backup-after.json').write_bytes(Path('/root/clubunio-backups/erpnext-prod/latest.json').read_bytes())
    result.update(image_id=image_id,app_services_verified=len(SERVICES),database_images_unchanged=True,https=True,sso_http_checks=True,
        installed_version='0.0.6',upstream_commit='48b8a0864179c6a47b76390cc098633209f56a9f',identity_rows_unchanged=True,
        lock_sha256=hashlib.sha256(lock_path.read_bytes()).hexdigest())
    (home/'installed.json').write_text(json.dumps(result,indent=2));print(json.dumps(result))

if __name__=='__main__':main()

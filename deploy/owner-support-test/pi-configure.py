"""Configure distinct DEV/Stage owner API users exclusively on ERPNext Pi."""
import hashlib, json, os, subprocess
from pathlib import Path

def main():
    assert os.geteuid()==0;os.umask(0o077);home=Path(__file__).resolve().parent
    proof=json.loads((home/'copy-proof.json').read_text());assert all(proof[k]for k in ['financial_api_denied','integration_cannot_publish','existing_business_rows_unchanged'])
    source=(home/'configure.py').read_text().replace("['https://app.clubunio.com','https://stage.clubunio.com','https://dev.clubunio.ch']","['https://stage.clubunio.com','https://dev.clubunio.ch']")
    code="""import os,sys,json,frappe,hashlib
p=json.load(sys.stdin);os.chdir('/home/frappe/frappe-bench/sites');frappe.init(site='erp-dev.clubunio.com',sites_path='.');frappe.connect();frappe.set_user('Administrator');frappe.flags.mute_emails=True
assert frappe.local.site=='erp-dev.clubunio.com'
assert frappe.db.count('Email Account',{'enable_outgoing':1})==0,'Pi must have no outgoing mail account'
tables=['Company','Customer','Issue','Sales Invoice','Payment Entry','Bank Transaction']
columns={t:p['baseline_columns'][t]for t in tables}
def facts():
 return {t:hashlib.sha256(json.dumps(sorted(json.dumps(dict(r),sort_keys=True,default=str)for r in frappe.db.sql('SELECT '+','.join('`'+c+'`'for c in columns[t])+' FROM `tab'+t+'`',as_dict=True))).encode()).hexdigest()for t in tables}
before=facts();assert before=={t:p['baseline_hashes'][t]for t in tables},'Original Pi business data differs from verified backup';result={}
for env in ['dev','stage']:
 scope={};exec(p['source'],scope);scope['USER']='owner-interface-'+env+'@example.invalid';scope['ROLE']='ClubUnio Test Owner Interface'
 result[env]=scope['configure'](p['copy'])
assert before==facts(),'Existing Pi business data changed'
assert result['dev']['api_key']!=result['stage']['api_key']
frappe.destroy();print('PRIVATE_OWNER_CREDENTIALS='+json.dumps(result))
"""
    p=subprocess.run(['docker','exec','-i','clubunio-erp-dev-backend-1','/home/frappe/frappe-bench/env/bin/python','-c',code], input=json.dumps({'source':source,'copy':json.loads((home/'translations.json').read_text()),'baseline_columns':proof['baseline_columns'],'baseline_hashes':proof['baseline_hashes']}).encode(),capture_output=True,timeout=240)
    if p.returncode:
        (home/'configure-private.log').write_bytes(p.stdout+p.stderr);raise RuntimeError('Pi configuration failed; private log retained')
    private=json.loads(next(x.split('=',1)[1]for x in p.stdout.decode().splitlines()if x.startswith('PRIVATE_OWNER_CREDENTIALS=')))
    (home/'credentials.json').write_text(json.dumps(private));(home/'credentials.json').chmod(0o600)
    result={'site':'erp-dev.clubunio.com','separate_api_users':True,'existing_business_data_preserved':True,'outbound_mail_accounts':0,'financial_permissions':False}
    (home/'configured.json').write_text(json.dumps(result,indent=2));print(json.dumps(result))

if __name__=='__main__':main()

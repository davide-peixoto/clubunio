"""Read-only owner ERP preservation and delivery proof; no contact data output."""
import json
import os
from pathlib import Path
import subprocess
import sys


def main():
    home = Path(__file__).resolve().parent
    mode = sys.argv[1]
    if mode not in ['before', 'after', 'after_native']:
        raise RuntimeError('Invalid verification mode')
    before = json.loads((home / 'erp-before.json').read_text()) if mode != 'before' else None
    original_notes = json.loads((home / 'original-note-rows.json').read_text()) if mode == 'after_native' else None
    expected = json.loads((home / 'expected-request-ids.json').read_text())
    code = """import os,sys,json,hashlib,frappe
p=json.load(sys.stdin);os.chdir('/home/frappe/frappe-bench/sites');frappe.init(site='erp.clubunio.com');frappe.connect()
try:
 def rows(t,names=None):
  where='' if names is None else ' WHERE name IN ('+','.join(['%s']*len(names))+')'
  values=frappe.db.sql('SELECT * FROM `tab'+t+'`'+where+' ORDER BY name',tuple(names or []),as_dict=True) if names is None or names else []
  return hashlib.sha256(json.dumps(values,default=str,sort_keys=True).encode()).hexdigest()
 protected=['Company','Account','Customer','Supplier','Opportunity','Quotation','Sales Invoice','Payment Entry','Bank Transaction','Communication','Email Queue']
 before=p.get('before');names=frappe.get_all('Lead',pluck='name');notes=frappe.get_all('CRM Note',pluck='name')
 if before:
  assert names==before['leads'] or sorted(names)==sorted(before['leads']), 'Unexpected new lead'
  assert all(rows(t)==h for t,h in before['protected'].items()),'Protected ERP data changed'
  metadata_updates=0
  if p.get('original_notes') is None:
   assert rows('CRM Note',before['notes'])==before['notes_sha256'],'Existing notes changed'
  else:
   originals=p['original_notes']
   assert hashlib.sha256(json.dumps(originals,sort_keys=True).encode()).hexdigest()==before['notes_sha256'],'Backup does not match pre-release notes'
   assert sorted(r['name'] for r in originals)==sorted(before['notes']),'Wrong original note set'
   for original in originals:
    current=json.loads(json.dumps(frappe.db.sql('SELECT * FROM `tabCRM Note` WHERE name=%s',(original['name'],),as_dict=True)[0],default=str))
    changed={k for k in original if original[k]!=current[k]}
    assert changed <= {'modified','modified_by'},'Existing note business fields changed'
    if changed:
     assert current['modified_by']=='website-crm@clubunio.com' and current['modified']>=original['modified'],'Unexpected note audit change'
     metadata_updates+=1
  for name,values in before['lead_fields'].items():
   lead=frappe.get_doc('Lead',name)
   assert {k:lead.get(k) for k in values}==values,'Lead contact fields changed'
  delivered=[]
  for identity in p['expected']:
   match=frappe.get_all('CRM Note',filters={'custom_clubunio_request_id':identity},fields=['parent','parenttype'])
   assert len(match)==1 and match[0].parenttype=='Lead','Missing or duplicate note'
   assert match[0].parent in before['leads'],'Unexpected contact'
   delivered.append(match[0].parent)
  assert len(notes)==len(before['notes'])+len(p['expected']),'Unexpected note changes'
  print(json.dumps({'leads':len(names),'existing_contacts_reused':len(delivered),'leads_preserved':True,'existing_note_content_preserved':True,'native_note_audit_updates':metadata_updates,'protected_tables_preserved':len(protected),'linked_leads':sorted(delivered)}))
 else:
  fields=['first_name','last_name','company_name','email_id','mobile_no','phone','status','utm_source','lead_owner']
  result={'leads':names,'notes':notes,'notes_sha256':rows('CRM Note',notes),'protected':{t:rows(t) for t in protected},'lead_fields':{n:{k:frappe.get_doc('Lead',n).get(k) for k in fields} for n in names}}
  print(json.dumps(result))
finally:frappe.db.rollback();frappe.destroy()
"""
    result = subprocess.run(['docker','exec','-i','clubunio-erp-prod-backend-1',
        '/home/frappe/frappe-bench/env/bin/python','-B','-c',code],
        input=json.dumps({'before':before,'expected':expected,'original_notes':original_notes}).encode(),capture_output=True,timeout=120)
    if result.returncode:
        (home/'verify-private.log').write_bytes(result.stdout+result.stderr)
        raise RuntimeError('Read-only ERP verification failed; inspect private log')
    proof=json.loads(result.stdout)
    if mode=='before':
        os.umask(0o077);(home/'erp-before.json').write_text(json.dumps(proof))
        print(json.dumps({'baseline_saved':True,'leads':len(proof['leads']),'notes':len(proof['notes'])}))
    else:
        (home/'live-proof.json').write_text(json.dumps(proof,indent=2));print(json.dumps(proof))


if __name__=='__main__':main()

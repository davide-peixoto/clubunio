"""Pinned downstream policy: manual Swiss QR, no payment/submit automation."""
import ast
import csv
import hashlib
import json
from pathlib import Path
import sys

root=Path(sys.argv[1]);policy=Path(__file__).resolve().parent
manifest=json.loads((policy/'upstream.json').read_text())
for name,digest in manifest['files'].items():
    assert hashlib.sha256((root/name).read_bytes()).hexdigest()==digest,name
app=root/'swiss_accounting_software'
hooks=app/'hooks.py';s=hooks.read_text()
s=s.replace('"route": "/desk/swiss-finance/bank-statement-import"','"route": "/desk/swiss-finance/swiss-qr-bill-settings"')
s+='\n# ClubUnio policy: no automatic matching, invoice artifacts or scheduled jobs.\ndoc_events = {}\nscheduler_events = {}\n'
hooks.write_text(s)
bank=app/'camt_erpnext/bank_transaction_auto_match.py';s=bank.read_text()
for signature in ['def bank_transaction_auto_match(doc, event=None):','def _try_match_sales_invoice(doc):','def _create_and_link_payment(doc, inv, match):']:
    assert s.count(signature)==1
    s=s.replace(signature,signature+'\n\t# Intentionally unconditional; enabling requires a reviewed image release.\n\tfrappe.throw(frappe._("Automatic payment processing is disabled for ClubUnio."), frappe.PermissionError)')
bank.write_text(s)
settings=app/'swiss_qr_bill/doctype/swiss_qr_bill_settings/swiss_qr_bill_settings.json';d=json.loads(settings.read_text())
for f in d['fields']:
    if f['fieldname']in ['si_qr_on_submit','threshold_payment_difference','assign_unreconciled_transactions_to']:
        f.update(hidden=1,read_only=1)
        if f['fieldname']=='si_qr_on_submit':f['default']='0'
settings.write_text(json.dumps(d,ensure_ascii=False,indent=1)+'\n')
# Existing vendor CAMT errors were not marked for translation.
camt=app/'camt_erpnext/bank_statement_import.py';s=camt.read_text()
for text in ['A local CAMT attachment is required.','Invalid CAMT attachment path.','You do not have access to this CAMT attachment.']:
    s=s.replace('frappe.throw("'+text+'",','frappe.throw(frappe._("'+text+'"),')
camt.write_text(s)
strings=json.loads((policy/'ui-strings.json').read_text(encoding='utf-8'))
de=json.loads((policy/'de.json').read_text(encoding='utf-8'));assert set(strings)==set(de)
en={key:key for key in strings};en.update({'Steuerziffer CH':'Swiss tax code','Steuerziffer CH ':'Swiss tax code'})
(app/'translations').mkdir(exist_ok=True)
for language,values in [('de',de),('en',en)]:
    for key,value in values.items():
        assert value and all(key.count('{'+str(n)+'}')==value.count('{'+str(n)+'}')for n in range(5)),key
    with (app/'translations'/f'{language}.csv').open('w',newline='',encoding='utf-8')as f:csv.writer(f).writerows(sorted(values.items()))
for f in app.rglob('*.py'):ast.parse(f.read_text(),filename=str(f))
(root/'CLUBUNIO-POLICY.json').write_text(json.dumps({'upstream_commit':manifest['commit'],'payment_automation':False,'document_event_hooks':False,'scheduled_jobs':False,'languages':['de','en']},indent=2))

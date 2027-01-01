"""Private deployment helpers; no credentials in arguments or returned logs."""
import json
from pathlib import Path
import subprocess


def package(home):
    mapping = {'policy': 'policy.py', 'configure': 'configure.py', 'guards': 'guards.py',
        'api': 'api.py', 'engine': 'engine.py', 'case_js': 'case.js', 'mail_js': 'mail.js',
        'lead_js': 'lead.js', 'list_js': 'list.js', 'email_html': 'email.html', 'quotation_html': 'quotation.html', 'verify': 'verify.py'}
    data = {k: (home / name).read_text() for k, name in mapping.items()}
    data.update(copy=json.loads((home / 'copy.json').read_text()), logo=(home / 'logo.base64').read_text(),bookings=json.loads((home/'bookings.json').read_text()))
    return data


def native(home, action, before=None):
    code = """import os,sys,json,types,frappe
p=json.load(sys.stdin)
m=types.ModuleType('policy');exec(p['policy'],m.__dict__);sys.modules['policy']=m
os.chdir('/home/frappe/frappe-bench/sites');frappe.init(site='erp.clubunio.com');frappe.connect()
try:
 frappe.set_user('Administrator')
 if p['action']=='setup':
  exec(p['configure']);r=setup(p)
 elif p['action']=='before':
  exec(p['verify']);r=inspect_state()
 elif p['action']=='after':
  exec(p['verify']);r=verify(p['before'])
 print('CU_SALES_HOST='+json.dumps(r))
finally:frappe.db.rollback();frappe.destroy()
"""
    payload = dict(package(home), action=action, before=before, isolated_test=False)
    result = subprocess.run(['docker', 'exec', '-i', 'clubunio-erp-prod-backend-1',
        '/home/frappe/frappe-bench/env/bin/python', '-B', '-c', code],
        input=json.dumps(payload).encode(), capture_output=True, timeout=240)
    if result.returncode:
        (home / ('native-' + action + '-private.log')).write_bytes(result.stdout + result.stderr)
        raise RuntimeError('native_owner_sales_failed:' + action)
    line = next(s for s in result.stdout.decode().splitlines() if s.startswith('CU_SALES_HOST='))
    return json.loads(line.split('=', 1)[1])

"""Root-private launcher. Existing pinned owner ERP only; aggregate output."""
import fcntl
import json
import os
from pathlib import Path
import re
import subprocess
import time

BASE = Path('/opt/clubunio-owner-sales')
STATE = Path('/var/lib/clubunio-owner-sales')


def claim(directory, name):
    if not re.fullmatch(r'CU-MAIL-[0-9]{4}-[0-9]{5,}', name):
        raise RuntimeError('invalid_sales_mail_id')
    path = Path(directory) / (name + '.intent')
    try:
        fd = os.open(path, os.O_WRONLY | os.O_CREAT | os.O_EXCL | os.O_NOFOLLOW, 0o600)
    except FileExistsError:
        return False
    with os.fdopen(fd, 'w') as stream:
        stream.write(json.dumps({'mail': name, 'claimed_at': int(time.time())}))
        stream.flush(); os.fsync(stream.fileno())
    directory_fd = os.open(directory, os.O_RDONLY | os.O_DIRECTORY)
    try: os.fsync(directory_fd)
    finally: os.close(directory_fd)
    return True


def main():
    if os.geteuid() != 0:
        raise RuntimeError('private_worker_required')
    os.umask(0o077)
    lock = (STATE / '.lock').open('a')
    try:
        fcntl.flock(lock, fcntl.LOCK_EX | fcntl.LOCK_NB)
    except BlockingIOError:
        return
    code = """import os,sys,json,types,frappe
p=json.load(sys.stdin)
policy=types.ModuleType('policy');exec(p['policy'],policy.__dict__);sys.modules['policy']=policy
os.chdir('/home/frappe/frappe-bench/sites');frappe.init(site='erp.clubunio.com');frappe.connect()
try:
 exec(p['engine'])
 if p['action']=='prepare':result=run()
 elif p['action']=='dispatch':result={'outcome':deliver_one(p['name'])}
 elif p['action']=='review':
  frappe.set_user('sales-crm@clubunio.com')
  if frappe.db.get_value('ClubUnio Sales Mail',p['name'],'status')=='Approved':
   language=frappe.db.get_value('ClubUnio Sales Mail',p['name'],'language')
   frappe.db.set_value('ClubUnio Sales Mail',p['name'],{'status':'Review','delivery_message':frappe._('A previous delivery attempt is recorded. Check the message ID before sending again.',lang=language)})
   frappe.db.commit()
  result={'outcome':'review'}
 print('CU_SALES_RESULT='+json.dumps(result))
finally:frappe.db.rollback();frappe.destroy()
"""
    sources = {n: (BASE / (n + '.py')).read_text() for n in ['policy', 'engine']}
    def invoke(action, name=None):
        result = subprocess.run(['docker', 'exec', '-i', 'clubunio-erp-prod-backend-1',
            '/home/frappe/frappe-bench/env/bin/python', '-B', '-c', code],
            input=json.dumps(dict(sources, action=action, name=name)).encode(), capture_output=True, timeout=50)
        if result.returncode:
            raise RuntimeError('sales_worker_failed')
        line = next(s for s in result.stdout.decode().splitlines() if s.startswith('CU_SALES_RESULT='))
        return json.loads(line.split('=', 1)[1])
    try:
        stats = invoke('prepare')
        for name in stats.pop('approved', []):
            action = 'dispatch' if claim(STATE, name) else 'review'
            outcome = invoke(action, name)['outcome']
            if outcome in stats:
                stats[outcome] += 1
        status = dict(healthy=not stats.get('review'), counters=stats)
    except Exception:
        status = {'healthy': False, 'error': 'sales_worker_failed_or_delivery_uncertain'}
    status['checked_at'] = int(time.time())
    temporary = STATE / 'health.next'
    temporary.write_text(json.dumps(status)); temporary.chmod(0o600); temporary.replace(STATE / 'health.json')
    print(json.dumps(status))
    return int(not status['healthy'])


if __name__ == '__main__':
    raise SystemExit(main())

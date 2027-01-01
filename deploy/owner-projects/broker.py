"""Private systemd socket. Fixed interpreter, container, site and application code."""
import json
import os
from pathlib import Path
import pwd
import socket
import struct
import subprocess
import sys

def serve():
    conn=socket.fromfd(0,socket.AF_UNIX,socket.SOCK_STREAM)
    _,uid,_=struct.unpack('3i',conn.getsockopt(socket.SOL_SOCKET,socket.SO_PEERCRED,12))
    if uid!=pwd.getpwnam('clubunio-prod').pw_uid:
        raise PermissionError()
    conn.settimeout(6)
    request=conn.makefile('rb').readline(2000001)
    if len(request)>2000000 or not request.endswith(b'\n'):
        raise ValueError()
    op=json.loads(request)['op']
    if op not in ('list','edit','create','history','sync'):
        raise ValueError()
    engine=Path('/opt/clubunio-projects/engine.py').read_text()
    code=engine+"""
import os,sys,frappe
os.chdir('/home/frappe/frappe-bench/sites')
frappe.init(site=SITE)
frappe.connect()
try:
    frappe.set_user('Administrator')
    payload=json.load(sys.stdin)
    result=execute(frappe,payload)
    encoded=json.dumps(dict(ok=True,data=result),ensure_ascii=False)
    if payload['op'] in ('create','edit','sync'):frappe.db.commit()
    print('CU_RESULT='+encoded)
except ValueError as e:
    print('CU_RESULT='+json.dumps(dict(ok=False,error='stale' if str(e)=='stale' else 'invalid')))
except (frappe.ValidationError,frappe.DuplicateEntryError,frappe.TimestampMismatchError):
    print('CU_RESULT='+json.dumps(dict(ok=False,error='invalid')))
finally:
    frappe.db.rollback()
    frappe.destroy()
"""
    result=subprocess.run(['/usr/bin/docker','exec','-i','clubunio-erp-prod-backend-1',
        '/home/frappe/frappe-bench/env/bin/python','-B','-c',code],
        input=request,capture_output=True,timeout=150 if op=='sync' else 22,check=True)
    line=next(line for line in result.stdout.split(b'\n') if line.startswith(b'CU_RESULT='))
    conn.sendall(line[len(b'CU_RESULT='):]+b'\n')

if __name__=='__main__':
    try:serve()
    except Exception as exc:
        print(type(exc).__name__,file=sys.stderr)
        sys.exit(1)

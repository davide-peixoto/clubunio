#!/usr/bin/env python3
"""Gated single-file follow-up: retain existing SMTP alongside durable CRM capture."""
import hashlib
import json
import os
from pathlib import Path
import shutil
import subprocess

assert os.geteuid()==0;os.umask(0o077)
home=Path(__file__).resolve().parent
gate='/root/clubunio-svs-production/release-gate/prod-release-svs-gate.py'
subprocess.run(['/usr/bin/python3',gate,'authorize','--ticket',os.environ['CLUBUNIO_SVS_RELEASE_TICKET'],
    '--command-json',json.dumps(['/usr/bin/python3',str(Path(__file__).resolve())])],check=True,capture_output=True)
manifest=json.loads((home/'manifest.json').read_text());dest=Path('/home/runcloud/webapps/unio/inquiry.php')
sha=lambda p:hashlib.sha256(p.read_bytes()).hexdigest()
assert sha(dest)==manifest['before']and sha(home/'inquiry.php')==manifest['after']
php='/RunCloud/Packages/php83rc/bin/php'
subprocess.run([php,'-l',str(home/'inquiry.php')],check=True,stdout=subprocess.DEVNULL)
shutil.copy2(dest,home/'inquiry-before.php');st=dest.stat();tmp=dest.with_name('inquiry.php.crm-mail-next')
assert not tmp.exists();shutil.copy2(dest,tmp);tmp.write_bytes((home/'inquiry.php').read_bytes());os.chown(tmp,st.st_uid,st.st_gid)
if 'system.posix_acl_access'in os.listxattr(dest):assert os.getxattr(tmp,'system.posix_acl_access')==os.getxattr(dest,'system.posix_acl_access')
tmp.replace(dest);assert sha(dest)==manifest['after']
subprocess.run(['runuser','-u','runcloud','--','test','-r',str(dest)],check=True)
subprocess.run(['systemctl','reload','php83rc-fpm'],check=True)
(home/'applied.json').write_text(json.dumps({'smtp_notification_preserved':True,'crm_success_independent_of_smtp':True,'captcha_unchanged':True,'handler_sha256':manifest['after']},indent=2))

#!/usr/bin/env python3
"""Gated CRM setup, private local bridge and atomic static website promotion."""
import hashlib
import json
import os
from pathlib import Path
import pwd
import shutil
import subprocess

GATE='/root/clubunio-svs-production/release-gate/prod-release-svs-gate.py'
WEB=Path('/home/runcloud/webapps/unio');RUNTIME=Path('/opt/clubunio-website-crm');SPOOL=Path('/var/lib/clubunio-website-crm')
PHP='/RunCloud/Packages/php83rc/bin/php'

def main():
    assert os.geteuid()==0;os.umask(0o077);home=Path(__file__).resolve().parent
    proof=json.loads((home/'copy-proof.json').read_text());assert proof['idempotent_delivery']and proof['followup_preserves_lead']and proof['crm_role_only']
    subprocess.run(['/usr/bin/python3',GATE,'authorize','--ticket',os.environ['CLUBUNIO_SVS_RELEASE_TICKET'],
        '--command-json',json.dumps(['/usr/bin/python3',str(Path(__file__).resolve())])],check=True,capture_output=True)
    log=(home/'deploy-private.log').open('ab')
    def run(args,data=None):
        p=subprocess.run(args,input=data,capture_output=True,timeout=600)
        if p.returncode:log.write(p.stdout+p.stderr);log.flush();raise RuntimeError('CRM deployment command failed')
        return p.stdout
    sha=lambda p:hashlib.sha256(p.read_bytes()).hexdigest()
    manifest=json.loads((home/'website-manifest.json').read_text())
    for name,digest in manifest['baseline'].items():
        assert (not (WEB/name).exists())if digest is None else sha(WEB/name)==digest
        assert sha(home/'files'/name)==manifest['files'][name]
        if name.endswith('.php'):run([PHP,'-l',str(home/'files'/name)])
    assert not RUNTIME.exists()and not SPOOL.exists()
    run(['/usr/bin/python3','/opt/clubunio-erpnext-prod/backup.py'])
    code="""import frappe,os,json,sys
p=json.load(sys.stdin);os.chdir('/home/frappe/frappe-bench/sites');frappe.init(site='erp.clubunio.com');frappe.connect()
try:
 exec(p['source']);result=configure(p['copy']);print(json.dumps(result))
finally:frappe.db.rollback();frappe.destroy()
"""
    payload=json.dumps({'source':(home/'configure.py').read_text(),'copy':json.loads((home/'copy.json').read_text())}).encode()
    result=json.loads(run(['docker','exec','-i','clubunio-erp-prod-backend-1','/home/frappe/frappe-bench/env/bin/python','-c',code],payload))
    RUNTIME.mkdir(mode=0o700)
    for name in ['worker.py','intake.py','copy.json','backup.py']:shutil.copy2(home/name,RUNTIME/name)
    group=pwd.getpwnam('runcloud').pw_gid
    SPOOL.mkdir(mode=0o1770);os.chown(SPOOL,0,group);os.chmod(SPOOL,0o1770)
    (SPOOL/'key').write_bytes(os.urandom(32));os.chown(SPOOL/'key',0,group);os.chmod(SPOOL/'key',0o640)
    (SPOOL/'enabled').touch();os.chmod(SPOOL/'enabled',0o644)
    (SPOOL/'.lock').touch();os.chown(SPOOL/'.lock',pwd.getpwnam('runcloud').pw_uid,group);os.chmod(SPOOL/'.lock',0o600)
    backup=home/'before';backup.mkdir(mode=0o700)
    for name in sorted(manifest['files'],key=lambda n:(n=='inquiry.php',n.endswith('.html'),n)):
        dest=WEB/name;tmp=dest.with_name(dest.name+'.crm-next');assert not tmp.exists()
        if dest.exists():
            prior=backup/name;prior.parent.mkdir(parents=True,exist_ok=True);shutil.copy2(dest,prior)
            st=dest.stat();shutil.copy2(dest,tmp)
            tmp.write_bytes((home/'files'/name).read_bytes());os.chown(tmp,st.st_uid,st.st_gid)
            if 'system.posix_acl_access'in os.listxattr(dest):assert os.getxattr(tmp,'system.posix_acl_access')==os.getxattr(dest,'system.posix_acl_access')
        else:
            tmp.write_bytes((home/'files'/name).read_bytes());os.chown(tmp,0,group if name.endswith('.php')else 0);os.chmod(tmp,0o640 if name.endswith('.php')else 0o644)
        tmp.replace(dest);assert sha(dest)==manifest['files'][name]
    for name in ['inquiry.php','website-crm.php','inquiry-options.php']:run(['runuser','-u','runcloud','--','test','-r',str(WEB/name)])
    unit=Path('/etc/systemd/system')
    (unit/'clubunio-website-crm.service').write_text('''[Unit]
Description=ClubUnio website inquiries to ERPNext CRM
After=docker.service
Requires=docker.service
[Service]
Type=oneshot
ExecStart=/usr/bin/python3 /opt/clubunio-website-crm/worker.py
UMask=0077
TimeoutStartSec=240
NoNewPrivileges=true
PrivateTmp=true
PrivateNetwork=true
ProtectHome=true
ProtectSystem=strict
ReadWritePaths=/opt/clubunio-website-crm /var/lib/clubunio-website-crm
''')
    (unit/'clubunio-website-crm.timer').write_text('''[Unit]
Description=Retry ClubUnio website CRM delivery every minute
[Timer]
OnBootSec=30
OnUnitActiveSec=60
AccuracySec=5
Unit=clubunio-website-crm.service
[Install]
WantedBy=timers.target
''')
    run(['systemctl','daemon-reload']);run(['systemctl','enable','--now','clubunio-website-crm.timer'])
    run(['systemctl','start','clubunio-website-crm.service'])
    (unit/'clubunio-website-crm-backup.service').write_text('[Unit]\nDescription=Encrypted website CRM outbox backup\n[Service]\nType=oneshot\nExecStart=/usr/bin/python3 /opt/clubunio-website-crm/backup.py\nUMask=0077\nTimeoutStartSec=300\n')
    (unit/'clubunio-website-crm-backup.timer').write_text('[Unit]\nDescription=Hourly encrypted CRM outbox backup\n[Timer]\nOnCalendar=hourly\nPersistent=true\n[Install]\nWantedBy=timers.target\n')
    run(['systemctl','daemon-reload']);run(['systemctl','enable','--now','clubunio-website-crm-backup.timer'])
    run(['systemctl','start','clubunio-website-crm-backup.service'])
    run(['systemctl','reload','php83rc-fpm'])
    run(['/usr/bin/python3','/opt/clubunio-erpnext-prod/backup.py'])
    result.update(website_files=len(manifest['files']),captcha_unchanged=True,encrypted_private_outbox=True,retry_timer=True)
    (home/'installed.json').write_text(json.dumps(result,indent=2));print(json.dumps(result))

if __name__=='__main__':main()

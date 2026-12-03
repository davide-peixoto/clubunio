#!/usr/bin/env python3
"""Root-only, sealed release command: isolated ERP software, no company setup."""
import hashlib
import json
import os
from pathlib import Path
import secrets
import shutil
import subprocess
import sys
import time

ROOT = Path('/opt/clubunio-erpnext-prod')
DOMAIN = 'erp.clubunio.com'
GATE = '/root/clubunio-svs-production/release-gate/prod-release-svs-gate.py'
PROXY = Path('/etc/nginx-rc/conf.d/zz-clubunio-erp-prod.conf')
FILES = ['upstream-compose.yaml', 'upstream-mariadb.yaml', 'upstream-redis.yaml', 'production.yaml']

def main():
    assert os.geteuid() == 0
    os.umask(0o077)
    release = Path(__file__).resolve().parent
    subprocess.run(['/usr/bin/python3', GATE, 'authorize', '--ticket', os.environ['CLUBUNIO_SVS_RELEASE_TICKET'],
                    '--command-json', json.dumps(['/usr/bin/python3', str(Path(__file__).resolve()), *sys.argv[1:]])], check=True)
    resuming = sys.argv[1:] == ['--resume-tls']
    assert resuming or not ROOT.exists(), 'Existing deployment must use a separately reviewed update'
    assert not PROXY.exists()
    ROOT.mkdir(mode=0o700, exist_ok=resuming)
    log = (ROOT/'install-private.log').open('ab')
    def run(cmd, timeout=900, data=None):
        p = subprocess.run(cmd, input=data, stdout=subprocess.PIPE, stderr=subprocess.STDOUT, timeout=timeout, cwd=ROOT)
        log.write(p.stdout); log.flush()
        if p.returncode: raise RuntimeError('Command failed: '+Path(cmd[0]).name+'; see private install log')
        return p.stdout.decode()
    baseline = run(['mariadb', '-N', '-e', 'SELECT VERSION();']).strip()
    if not resuming:
        for name in FILES: shutil.copyfile(release/name, ROOT/name)
        password = secrets.token_hex(32)
        admin = secrets.token_urlsafe(36)
        (ROOT/'credentials.json').write_text(json.dumps({'site': DOMAIN, 'user': 'Administrator', 'password': admin}))
        (ROOT/'.env').write_text('ERPNEXT_VERSION=v16.62.0\nDB_PASSWORD='+password+'\nPULL_POLICY=missing\n')
        run(['apt-get','install','-y','--no-install-recommends','docker.io','docker-compose-v2','certbot'])
        run(['systemctl','enable','--now','docker'])
        compose = ['docker','compose','--project-name','clubunio-erp-prod']
        for name in FILES: compose += ['-f', name]
        run(compose+['config','--quiet'])
        images = json.loads((release/'images.expected.json').read_text())
        lock = {'services':{name:{'image':images['frappe/erpnext:v16.62.0']} for name in ['configurator','backend','frontend','websocket','queue-short','queue-long','scheduler']}}
        lock['services'].update({'db':{'image':images['mariadb:11.8']},'redis-cache':{'image':images['redis:8.6-alpine']},'redis-queue':{'image':images['redis:8.6-alpine']}})
        (ROOT/'images.lock.json').write_text(json.dumps(lock,indent=2))
        compose += ['-f','images.lock.json']
        run(compose+['pull'], timeout=1800)
        run(compose+['up','-d','db','redis-cache','redis-queue','configurator'],timeout=300)
        run(compose+['wait','configurator'],timeout=300)
        # Passwords are sent to a short-lived process over stdin, never CLI/tool output.
        code = '''import json,sys,subprocess
    p=json.load(sys.stdin)
    subprocess.run(['bench','new-site',p['site'],'--mariadb-user-host-login-scope=%','--db-root-username=root','--db-root-password='+p['db'],'--admin-password='+p['admin'],'--install-app=erpnext'],check=True)
    '''
        payload=json.dumps({'site':DOMAIN,'db':password,'admin':admin})
        run(compose+['run','--rm','-T','backend','python','-c',code],timeout=1800,data=payload.encode())
        for key,value in [('host_name','https://'+DOMAIN),('language','de'),('time_zone','Europe/Zurich'),('mute_emails','true'),('pause_scheduler','true')]:
            run(compose+['run','--rm','-T','backend','bench','--site',DOMAIN,'set-config',key,value])
        run(compose+['up','-d'],timeout=300)
        for attempt in range(90):
            p=subprocess.run(['curl','-fsS','-H','Host: '+DOMAIN,'http://127.0.0.1:18080/api/method/ping'],stdout=subprocess.PIPE,stderr=subprocess.DEVNULL)
            if p.returncode==0 and json.loads(p.stdout).get('message')=='pong': break
            time.sleep(2)
        else: raise RuntimeError('Local application health failed')
    else:
        for name in FILES:
            assert (ROOT/name).read_bytes()==(release/name).read_bytes(), name
        assert (ROOT/'credentials.json').is_file()
        compose=['docker','compose','--project-name','clubunio-erp-prod']
        for name in FILES+['images.lock.json']:compose+=['-f',name]
        images=json.loads((release/'images.expected.json').read_text())
        installed=json.loads((ROOT/'images.lock.json').read_text())
        assert installed['services']['db']['image']==images['mariadb:11.8']
        assert installed['services']['backend']['image']==images['frappe/erpnext:v16.62.0']
        assert json.loads(run(['curl','-fsS','-H','Host: '+DOMAIN,'http://127.0.0.1:18080/api/method/ping']))['message']=='pong'
    acme=Path('/opt/clubunio-erpnext-acme');acme.mkdir(mode=0o755,exist_ok=True)
    acme.chmod(0o755)
    for part in [acme/'.well-known',acme/'.well-known/acme-challenge']:
        part.mkdir(mode=0o755,exist_ok=True);part.chmod(0o755)
    http='server {\n listen 80;\n listen [::]:80;\n server_name '+DOMAIN+';\n location ^~ /.well-known/acme-challenge/ { root '+str(acme)+'; }\n location / { return 301 https://$host$request_uri; }\n}\n'
    PROXY.write_text(http)
    try:
        run(['/usr/local/sbin/nginx-rc','-t'])
        run(['systemctl','reload','nginx-rc'])
        run(['certbot','certonly','--webroot','-w',str(acme),'-d',DOMAIN,'--non-interactive','--agree-tos','--register-unsafely-without-email'],timeout=300)
        ssl='''server {
 listen 443 ssl;
 listen [::]:443 ssl;
 server_name erp.clubunio.com;
 ssl_certificate /etc/letsencrypt/live/erp.clubunio.com/fullchain.pem;
 ssl_certificate_key /etc/letsencrypt/live/erp.clubunio.com/privkey.pem;
 ssl_protocols TLSv1.2 TLSv1.3;
 client_max_body_size 20m;
 location / {
  proxy_pass http://127.0.0.1:18080;
  proxy_http_version 1.1;
  proxy_set_header Host $host;
  proxy_set_header X-Forwarded-Proto https;
  proxy_set_header X-Forwarded-For $proxy_add_x_forwarded_for;
  proxy_set_header Upgrade $http_upgrade;
  proxy_set_header Connection "upgrade";
  proxy_read_timeout 120s;
 }
}
'''
        PROXY.write_text(http+ssl)
        run(['/usr/local/sbin/nginx-rc','-t']);run(['systemctl','reload','nginx-rc'])
        # nginx reload is asynchronous; old workers may briefly serve the default vhost.
        for attempt in range(45):
            probe=subprocess.run(['curl','--connect-timeout','5','--max-time','10','-fsS','https://'+DOMAIN+'/api/method/ping'],stdout=subprocess.PIPE,stderr=subprocess.PIPE)
            if probe.returncode==0 and json.loads(probe.stdout).get('message')=='pong': break
            time.sleep(2)
        else: raise RuntimeError('Verified public HTTPS health failed after nginx reload')
    except BaseException:
        PROXY.unlink(missing_ok=True)
        subprocess.run(['/usr/local/sbin/nginx-rc','-t'],stdout=log,stderr=log,check=True)
        subprocess.run(['systemctl','reload','nginx-rc'],check=True)
        raise
    assert run(['mariadb','-N','-e','SELECT VERSION();']).strip()==baseline
    renewal=Path('/etc/letsencrypt/renewal-hooks/deploy/clubunio-erpnext-nginx')
    renewal.parent.mkdir(parents=True,exist_ok=True)
    renewal.write_text('#!/bin/sh\n/usr/local/sbin/nginx-rc -t && /bin/systemctl reload nginx-rc\n');renewal.chmod(0o700)
    (ROOT/'compose-command.json').write_text(json.dumps(compose))
    shutil.copyfile(release/'backup.py',ROOT/'backup.py')
    run(['/usr/bin/python3',str(ROOT/'backup.py')],timeout=600)
    service=Path('/etc/systemd/system/clubunio-erpnext-backup.service')
    service.write_text('[Unit]\nDescription=Encrypted ClubUnio ERPNext backup\nAfter=docker.service\n[Service]\nType=oneshot\nUMask=0077\nExecStart=/usr/bin/python3 /opt/clubunio-erpnext-prod/backup.py\n')
    Path('/etc/systemd/system/clubunio-erpnext-backup.timer').write_text('[Unit]\nDescription=Daily ClubUnio ERPNext backup\n[Timer]\nOnCalendar=*-*-* 03:40:00 Europe/Zurich\nPersistent=true\nRandomizedDelaySec=300\n[Install]\nWantedBy=timers.target\n')
    run(['systemctl','daemon-reload']);run(['systemctl','enable','--now','clubunio-erpnext-backup.timer'])
    proof={'status':'software_ready','domain':DOMAIN,'images':images,'runcloud_mariadb':baseline,'company_setup':False,'smtp_configured':False,'website_connected':False,'scheduler_paused':True}
    (ROOT/'deployed.json').write_text(json.dumps(proof,indent=2))
    print(json.dumps(proof))

if __name__=='__main__':main()

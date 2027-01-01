"""Restore a fresh owner ERP backup; run the native probe without external access."""
import gzip
import base64
import hashlib
import io
import json
import os
from pathlib import Path
import re
import secrets
import socket
import subprocess
import tarfile
import time
import uuid

from cryptography.hazmat.primitives.ciphers.aead import AESGCM

ROOT = Path('/opt/clubunio-erpnext-prod')
BACKUP = Path('/root/clubunio-backups/erpnext-prod')


def main():
    if os.geteuid() != 0 or socket.getfqdn() != 'vps.clubunio.com' or not __debug__:
        raise RuntimeError('Wrong execution context')
    os.umask(0o077)
    home = Path(__file__).resolve().parent
    log = (home / 'native-private.log').open('ab')
    def run(command, data=None, timeout=180):
        result = subprocess.run(command, input=data, capture_output=True, timeout=timeout)
        if result.returncode:
            log.write(result.stdout + result.stderr)
            log.flush()
            raise RuntimeError('Native copy operation failed; inspect private log')
        return result.stdout

    metadata = json.loads((BACKUP / 'latest.json').read_text())
    require_name = re.fullmatch(r'[0-9]{8}T[0-9]{6}Z\.aesgcm', metadata['file'])
    if not require_name:
        raise RuntimeError('Invalid backup name')
    archive = BACKUP / metadata['file']
    if time.time() - archive.stat().st_mtime > 3600:
        raise RuntimeError('A fresh ERP backup is required')
    encrypted = archive.read_bytes()
    if hashlib.sha256(encrypted).hexdigest() != metadata['sha256']:
        raise RuntimeError('Backup checksum mismatch')
    plain = AESGCM((BACKUP / 'backup.key').read_bytes()).decrypt(encrypted[:12], encrypted[12:], b'clubunio-erpnext-prod-v1')
    with tarfile.open(fileobj=io.BytesIO(plain), mode='r:gz') as tar:
        sql_member = max((m for m in tar.getmembers() if m.name.endswith('.sql.gz')), key=lambda m: (m.mtime, m.name))
        sql = gzip.decompress(tar.extractfile(sql_member).read())
        config = json.load(tar.extractfile('site/site_config.json'))
        files = {str(Path(m.name).relative_to('site')).replace('\\', '/'):
                 base64.b64encode(tar.extractfile(m).read()).decode()
                 for m in tar.getmembers() if m.isfile() and
                 (m.name.startswith('site/public/files/') or m.name.startswith('site/private/files/'))
                 and '..' not in Path(m.name).parts}

    image = run(['docker', 'inspect', 'clubunio-erp-prod-backend-1', '--format', '{{.Image}}']).decode().strip()
    if not re.fullmatch(r'sha256:[a-f0-9]{64}', image):
        raise RuntimeError('Invalid runtime image')
    apps = run(['docker', 'exec', 'clubunio-erp-prod-backend-1', 'cat', 'sites/apps.txt']).decode()
    suffix = uuid.uuid4().hex[:12]
    name = 'erp_sales_probe_' + suffix
    site = name + '.local'
    network = 'clubunio-sales-qa-' + suffix
    volume, redis, container = network + '-sites', network + '-redis', network + '-app'
    password = secrets.token_hex(32)
    compose = json.loads((ROOT / 'compose-command.json').read_text())
    def db(query, database=None):
        if database is not None and database != name:
            raise RuntimeError('Wrong rehearsal database')
        return run(compose + ['exec', '-T', 'db', 'sh', '-c',
            'MYSQL_PWD="$MYSQL_ROOT_PASSWORD" exec mariadb -uroot --batch --skip-column-names' + (' ' + database if database else '')], query)
    db(("CREATE DATABASE `" + name + "` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci; CREATE USER '" + name +
        "'@'%' IDENTIFIED BY '" + password + "'; GRANT ALL ON `" + name + "`.* TO '" + name + "'@'%';").encode())
    try:
        db(sql, name)
        run(['docker', 'network', 'create', '--internal', network])
        run(['docker', 'network', 'connect', '--alias', 'qa-db', network, 'clubunio-erp-prod-db-1'])
        run(['docker', 'volume', 'create', volume])
        redis_image = json.loads((ROOT / 'images.lock.json').read_text())['services']['redis-cache']['image']
        run(['docker', 'run', '-d', '--rm', '--name', redis, '--network', network, '--network-alias', 'qa-redis',
             '--memory=128m', redis_image, 'redis-server', '--save', '', '--appendonly', 'no'])
        config.update(db_name=name, db_user=name, db_password=password, db_host='qa-db',
                      host_name='https://' + site, mute_emails=True, pause_scheduler=True)
        code = """import os,sys,json,pathlib,base64,frappe
p=json.load(sys.stdin);base=pathlib.Path('/home/frappe/frappe-bench/sites');site=base/p['site'];site.mkdir(mode=0o700)
for name in ['logs','public','private']:(site/name).mkdir()
for name,value in p['files'].items():
 target=(site/name).resolve()
 if not target.is_relative_to(site.resolve()):raise RuntimeError('Invalid restored file path')
 target.parent.mkdir(parents=True,exist_ok=True);target.write_bytes(base64.b64decode(value))
(site/'site_config.json').write_text(json.dumps(p['config']));(site/'site_config.json').chmod(0o600)
(base/'common_site_config.json').write_text(json.dumps({'db_host':'qa-db','redis_cache':'redis://qa-redis:6379','redis_queue':'redis://qa-redis:6379','server_script_enabled':True}))
(base/'apps.txt').write_text(p['apps'])
os.chdir(base);frappe.init(site=p['site'],sites_path=str(base));frappe.connect()
try:
 exec(p['test']);proof=acceptance(p);print('META_QA_RESULT='+json.dumps(proof))
finally:frappe.db.rollback();frappe.destroy()
"""
        mapping = {'policy':'policy.py','configure':'configure.py','guards':'guards.py','api':'api.py',
                   'engine':'engine.py','case_js':'case.js','mail_js':'mail.js','lead_js':'lead.js',
                   'list_js':'list.js','email_html':'email.html','quotation_html':'quotation.html','test':'test_native.py'}
        payload = {k:(home/n).read_text() for k,n in mapping.items()}
        payload.update(site=site,config=config,apps=apps,copy=json.loads((home/'copy.json').read_text()),
                       logo=(home/'logo.base64').read_text(),files=files,bookings=json.loads((home/'bookings.json').read_text()),isolated_test=True)
        output = run(['docker', 'run', '--rm', '-i', '--name', container, '--network', network, '--memory=1500m', '--cpus=1.5',
                      '--mount', 'type=volume,source=' + volume + ',target=/home/frappe/frappe-bench/sites', image,
                      '/home/frappe/frappe-bench/env/bin/python', '-B', '-c', code], json.dumps(payload).encode(), 600)
        log.write(output)
        proof = json.loads(next(line.split('=', 1)[1] for line in output.decode().splitlines() if line.startswith('META_QA_RESULT=')))
        previews = {'preview_pdf': 'Offer-QA.pdf', 'preview_de': 'Email-DE-QA.html', 'preview_en': 'Email-EN-QA.html'}
        proof['preview_hashes'] = {}
        for key, filename in previews.items():
            value = proof.pop(key)
            content = base64.b64decode(value) if key == 'preview_pdf' else value.encode()
            (home / filename).write_bytes(content)
            proof['preview_hashes'][filename] = hashlib.sha256(content).hexdigest()
        if image != run(['docker', 'inspect', 'clubunio-erp-prod-backend-1', '--format', '{{.Image}}']).decode().strip():
            raise RuntimeError('Runtime changed during rehearsal')
        proof.update(image=image, backup=metadata['file'], internal_network=True, private_database=True,
                     source_hashes={f.name:hashlib.sha256(f.read_bytes()).hexdigest() for f in home.iterdir()
                                    if f.is_file() and f.suffix in ('.py','.js','.html','.json','.base64') and f.name not in ('native-proof.json',)})
        (home / 'native-proof.json').write_text(json.dumps(proof, indent=2))
        print(json.dumps(proof))
    finally:
        for target in [container, redis]:
            subprocess.run(['docker', 'rm', '-f', target], capture_output=True)
        subprocess.run(['docker', 'network', 'disconnect', network, 'clubunio-erp-prod-db-1'], capture_output=True)
        subprocess.run(['docker', 'network', 'rm', network], capture_output=True)
        subprocess.run(['docker', 'volume', 'rm', volume], capture_output=True)
        db(("DROP DATABASE `" + name + "`; DROP USER '" + name + "'@'%';").encode())


if __name__ == '__main__':
    main()

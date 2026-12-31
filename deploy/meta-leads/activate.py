"""Install only after the native ERP rehearsal and sealed ClubUnio PROD gate."""
import hashlib
import io
import json
import os
from pathlib import Path
import shutil
import socket
import subprocess
import tarfile
import time
import urllib.request

from cryptography.hazmat.primitives.ciphers.aead import AESGCM
from meta_model import require, validate_config, PAGE, FORM

GATE = '/root/clubunio-svs-production/release-gate/prod-release-svs-gate.py'
BASE = Path('/opt/clubunio-meta-leads')
STATE = Path('/var/lib/clubunio-meta-leads')
BACKUP = Path('/opt/clubunio-website-crm/backup.py')
RUNTIME_FILES = ['bridge.py', 'meta_model.py', 'intake.py', 'configure.py', 'copy.json',
                 'health.py', 'token-metadata.json']
UNITS = ['clubunio-meta-leads.service', 'clubunio-meta-leads.timer']
sha = lambda p: hashlib.sha256(p.read_bytes()).hexdigest()


def main():
    require(os.geteuid() == 0 and socket.getfqdn() == 'vps.clubunio.com', 'wrong_host')
    os.umask(0o077)
    home = Path(__file__).resolve().parent
    log = (home / 'deploy-private.log').open('ab')
    def run(args, data=None, timeout=300):
        result = subprocess.run(args, input=data, capture_output=True, timeout=timeout)
        if result.returncode:
            log.write(result.stdout + result.stderr); log.flush()
            raise RuntimeError('Owner command failed; inspect private deployment log')
        return result.stdout
    run(['/usr/bin/python3', GATE, 'authorize', '--ticket', os.environ['CLUBUNIO_SVS_RELEASE_TICKET'],
         '--command-json', json.dumps(['/usr/bin/python3', str(Path(__file__).resolve())])])
    manifest = json.loads((home / 'install-manifest.json').read_text())
    proof = json.loads((home / 'native-proof.json').read_text())
    require(0 <= time.time() - (home / 'native-proof.json').stat().st_mtime < 3600, 'rehearsal_stale')
    for field in ['native_erp', 'replay_idempotent', 'existing_contact_reused', 'do_not_contact_preserved',
                  'no_mail_or_financial_writes', 'internal_network', 'private_database']:
        require(proof.get(field) is True, 'native_rehearsal_required')
    for name, digest in proof['source_hashes'].items():
        require(sha(home / name) == digest, 'rehearsal_source_changed')
    image = run(['docker', 'inspect', 'clubunio-erp-prod-backend-1', '--format', '{{.Image}}']).decode().strip()
    require(image == proof['image'], 'erp_runtime_changed')
    require(sha(BACKUP) == manifest['website_backup_before'], 'backup_runtime_changed')
    require(not BASE.exists() and not STATE.exists(), 'already_installed')
    require(all(not (Path('/etc/systemd/system') / n).exists() for n in UNITS), 'unit_occupied')
    config = json.loads((home / 'config.verified.json').read_text())
    validate_config(config); require(config.get('enabled') is True, 'disabled')
    credential_path = Path(manifest['credential_file'])
    require(credential_path.is_file() and not credential_path.is_symlink(), 'private_credential_required')
    require(credential_path.stat().st_uid == 0 and credential_path.stat().st_mode & 0o077 == 0, 'unsafe_credential')
    credential = json.loads(credential_path.read_text())
    require(credential['page_id'] == PAGE, 'unapproved_scope')
    request = urllib.request.Request('https://graph.facebook.com/v27.0/me?fields=id',
                headers={'Authorization': 'Bearer ' + credential['page_access_token']})
    from bridge import NoRedirect
    with urllib.request.build_opener(NoRedirect()).open(request, timeout=20) as response:
        identity = json.load(response)
    require(identity.get('id') == PAGE, 'page_token_required')
    before = home / 'before'; before.mkdir(mode=0o700)
    shutil.copy2(BACKUP, before / 'website-backup.py')
    BASE.mkdir(mode=0o700); STATE.mkdir(mode=0o700)
    started = False
    try:
        for name in RUNTIME_FILES:
            shutil.copyfile(home / name, BASE / name); (BASE / name).chmod(0o600)
        shutil.copyfile(home / 'config.verified.json', BASE / 'config.json')
        shutil.copyfile(credential_path, BASE / 'credentials.json')
        (BASE / 'queue.key').write_bytes(os.urandom(32))
        for name in ['config.json', 'credentials.json', 'queue.key']:(BASE / name).chmod(0o600)
        (STATE / '.lock').touch(mode=0o600)
        code = """import os,sys,json,types,frappe
p=json.load(sys.stdin);m=types.ModuleType('meta_model');exec(p['model'],m.__dict__);sys.modules['meta_model']=m
os.chdir('/home/frappe/frappe-bench/sites');frappe.init(site='erp.clubunio.com');frappe.connect()
try:
 exec(p['source']);print('META_SETUP='+json.dumps(configure()))
finally:frappe.db.rollback();frappe.destroy()
"""
        run(['docker', 'exec', '-i', 'clubunio-erp-prod-backend-1', '/home/frappe/frappe-bench/env/bin/python',
             '-B', '-c', code], json.dumps({'model': (BASE / 'meta_model.py').read_text(),
                                          'source': (BASE / 'configure.py').read_text()}).encode())
        for name in UNITS:
            dest = Path('/etc/systemd/system') / name
            shutil.copyfile(home / name, dest); dest.chmod(0o644)
        run(['systemd-analyze', 'verify'] + [str(Path('/etc/systemd/system') / n) for n in UNITS])
        temporary = BACKUP.with_suffix('.meta-next')
        shutil.copyfile(home / 'website_backup.py', temporary); temporary.chmod(BACKUP.stat().st_mode & 0o777)
        os.replace(temporary, BACKUP)
        run(['systemctl', 'daemon-reload'])
        run(['systemctl', 'enable', '--now', 'clubunio-meta-leads.timer']); started = True
        run(['systemctl', 'start', 'clubunio-meta-leads.service'])
        first = json.loads((STATE / 'health.json').read_text())
        require(not first.get('errors') and not first.get('pending'), 'live_delivery_failed')
        run(['systemctl', 'start', 'clubunio-meta-leads.service'])
        second = json.loads((STATE / 'health.json').read_text())
        require(not second.get('errors') and not second.get('pending') and second.get('delivered') == 0
                and second.get('queued') == 0, 'replay_not_idempotent')
        run(['systemctl', 'start', 'clubunio-website-crm-backup.service'])
        folder = Path('/root/clubunio-backups/website-crm')
        metadata = json.loads((folder / 'latest.json').read_text())
        encrypted = (folder / metadata['file']).read_bytes()
        require(hashlib.sha256(encrypted).hexdigest() == metadata['sha256'], 'backup_checksum')
        key = Path('/root/clubunio-backups/erpnext-prod/backup.key').read_bytes()
        plain = AESGCM(key).decrypt(encrypted[:12], encrypted[12:], b'clubunio-website-crm-backup-v1')
        with tarfile.open(fileobj=io.BytesIO(plain), mode='r:gz') as archive:
            names = set(archive.getnames())
            require({'runtime', 'outbox', 'meta-runtime', 'meta-outbox', 'meta-runtime/credentials.json',
                     'meta-runtime/queue.key'} <= names, 'meta_backup_incomplete')
            require(archive.extractfile('meta-runtime/credentials.json').read() == (BASE / 'credentials.json').read_bytes(),
                    'backup_credential_mismatch')
            require(archive.extractfile('meta-runtime/queue.key').read() == (BASE / 'queue.key').read_bytes(),
                    'backup_key_mismatch')
        health = json.loads(run(['/usr/bin/python3', '-B', str(BASE / 'health.py')]))
        require(health['healthy'], 'health_check_failed')
        result = {'installed': True, 'first': first, 'replay': second, 'health': health,
                  'backup_verified': True, 'backup_file': metadata['file'], 'page': PAGE, 'form': FORM}
        (home / 'installed.json').write_text(json.dumps(result, indent=2));print(json.dumps(result))
    except Exception:
        if started:
            subprocess.run(['systemctl', 'disable', '--now', 'clubunio-meta-leads.timer'], capture_output=True)
            subprocess.run(['systemctl', 'stop', 'clubunio-meta-leads.service'], capture_output=True)
        # Preserve queue, credentials and already committed CRM notes for recovery.
        # Leave expanded backups in place once private Meta state exists.
        raise


if __name__ == '__main__':
    main()

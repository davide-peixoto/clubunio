"""Gated, in-place pilot-form extension; keep credentials, queues and old form."""
import fcntl
import hashlib
import json
import os
from pathlib import Path
import shutil
import socket
import subprocess
import time

from meta_model import require, validate_config, FORMS

GATE = '/root/clubunio-svs-production/release-gate/prod-release-svs-gate.py'
BASE = Path('/opt/clubunio-meta-leads')
STATE = Path('/var/lib/clubunio-meta-leads')
FILES = {'bridge.py': 'bridge.py', 'meta_model.py': 'meta_model.py',
         'intake.py': 'intake.py', 'copy.json': 'copy.json',
         'config.verified.json': 'config.json'}
sha = lambda p: hashlib.sha256(p.read_bytes()).hexdigest()


def main():
    require(os.geteuid() == 0 and socket.getfqdn() == 'vps.clubunio.com', 'wrong_host')
    os.umask(0o077)
    home = Path(__file__).resolve().parent
    log = (home / 'update-private.log').open('ab')
    def run(args, timeout=300):
        result = subprocess.run(args, capture_output=True, timeout=timeout)
        if result.returncode:
            log.write(result.stdout + result.stderr); log.flush()
            raise RuntimeError('Pilot update failed; inspect private release log')
        return result.stdout
    run(['/usr/bin/python3', GATE, 'authorize', '--ticket', os.environ['CLUBUNIO_SVS_RELEASE_TICKET'],
         '--command-json', json.dumps(['/usr/bin/python3', str(Path(__file__).resolve())])])
    proof = json.loads((home / 'native-proof.json').read_text())
    require(0 <= time.time() - (home / 'native-proof.json').stat().st_mtime < 3600, 'rehearsal_stale')
    for flag in ('native_erp', 'pilot_form', 'replay_idempotent', 'existing_contact_reused',
                 'do_not_contact_preserved', 'no_mail_or_financial_writes', 'internal_network', 'private_database'):
        require(proof.get(flag) is True, 'native_rehearsal_required')
    for name, digest in proof['source_hashes'].items():
        require(sha(home / name) == digest, 'rehearsal_source_changed')
    image = run(['docker', 'inspect', 'clubunio-erp-prod-backend-1', '--format', '{{.Image}}']).decode().strip()
    require(image == proof['image'], 'erp_runtime_changed')
    config = json.loads((home / 'config.verified.json').read_text())
    validate_config(config); require(config.get('enabled') is True, 'disabled')
    manifest = json.loads((home / 'update-manifest.json').read_text())
    for name, digest in manifest['before'].items():
        require(sha(BASE / name) == digest, 'runtime_changed')
    require(run(['systemctl', 'is-enabled', 'clubunio-meta-leads.timer']).strip() == b'enabled', 'timer_not_enabled')
    run(['systemctl', 'stop', 'clubunio-meta-leads.timer'])
    backup = home / 'before-update'
    backup.mkdir(mode=0o700)
    lock = (STATE / '.lock').open('a')
    replaced = False
    try:
        run(['systemctl', 'stop', 'clubunio-meta-leads.service'])
        fcntl.flock(lock, fcntl.LOCK_EX | fcntl.LOCK_NB)
        for name, digest in manifest['before'].items():
            require(sha(BASE / name) == digest, 'runtime_changed')
        protected = {n: sha(BASE / n) for n in ('credentials.json', 'queue.key', 'health.py', 'token-metadata.json')}
        receipts = {p.name: sha(p) for p in STATE.glob('*.sent')}
        pending = {p.name: sha(p) for p in STATE.glob('*.pending')}
        require(not pending, 'pending_delivery_requires_review')
        run(['/usr/bin/python3', str(home / 'verify_live.py'), 'before'])
        for target in FILES.values():
            shutil.copy2(BASE / target, backup / target)
        replaced = True
        for source, target in FILES.items():
            temporary = BASE / (target + '.pilot-next')
            require(not temporary.exists() and not temporary.is_symlink(), 'unsafe_state')
            shutil.copyfile(home / source, temporary); temporary.chmod(0o600)
            os.replace(temporary, BASE / target)
        fcntl.flock(lock, fcntl.LOCK_UN)
        # ExecStartPost checks the timer as well as delivery health. Restore the
        # enabled timer before starting the unchanged service, not afterwards.
        run(['systemctl', 'start', 'clubunio-meta-leads.timer'])
        run(['systemctl', 'start', 'clubunio-meta-leads.service'])
        first = json.loads((STATE / 'health.json').read_text())
        require(not first.get('errors') and not first.get('pending'), 'live_delivery_failed')
        require(set(first.get('forms', {})) == set(FORMS), 'form_coverage_missing')
        require(all(f['complete'] for f in first['forms'].values()), 'form_poll_incomplete')
        run(['systemctl', 'start', 'clubunio-meta-leads.service'])
        replay = json.loads((STATE / 'health.json').read_text())
        require(not replay.get('errors') and not replay.get('pending') and replay.get('queued') == 0
                and replay.get('delivered') == 0, 'replay_not_idempotent')
        require(all(sha(BASE / n) == h for n, h in protected.items()), 'protected_runtime_changed')
        require(all((STATE / n).is_file() and sha(STATE / n) == h for n, h in receipts.items()), 'old_receipts_changed')
        run(['/usr/bin/python3', str(home / 'verify_live.py'), 'after'])
        run(['systemctl', 'start', 'clubunio-website-crm-backup.service'])
        # Verify the encrypted backup actually contains the new runtime and old keys.
        import io
        import tarfile
        from cryptography.hazmat.primitives.ciphers.aead import AESGCM
        folder = Path('/root/clubunio-backups/website-crm')
        meta = json.loads((folder / 'latest.json').read_text())
        encrypted = (folder / meta['file']).read_bytes()
        require(hashlib.sha256(encrypted).hexdigest() == meta['sha256'], 'backup_checksum')
        plain = AESGCM(Path('/root/clubunio-backups/erpnext-prod/backup.key').read_bytes()).decrypt(
            encrypted[:12], encrypted[12:], b'clubunio-website-crm-backup-v1')
        with tarfile.open(fileobj=io.BytesIO(plain), mode='r:gz') as archive:
            for name in list(FILES.values()) + ['credentials.json', 'queue.key']:
                require(archive.extractfile('meta-runtime/' + name).read() == (BASE / name).read_bytes(), 'backup_runtime_mismatch')
        result = dict(updated=True, forms=list(FORMS), first=first, replay=replay,
                      protected_runtime_preserved=True, old_receipts_preserved=len(receipts), backup_verified=True)
        (home / 'updated.json').write_text(json.dumps(result, indent=2))
        print(json.dumps(result))
    except Exception:
        run(['systemctl', 'stop', 'clubunio-meta-leads.timer'])
        run(['systemctl', 'stop', 'clubunio-meta-leads.service'])
        # A rollback restores only code/configuration. Never delete delivery state or CRM data.
        if replaced:
            fcntl.flock(lock, fcntl.LOCK_EX)
            for target in FILES.values():
                temporary = BASE / (target + '.rollback-next')
                shutil.copy2(backup / target, temporary); os.replace(temporary, BASE / target)
            fcntl.flock(lock, fcntl.LOCK_UN)
        raise
    finally:
        lock.close()
        run(['systemctl', 'start', 'clubunio-meta-leads.timer'])


if __name__ == '__main__':
    main()

"""Sealed owner-only deployment. No customer email approval or financial writes."""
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

from host import native

GATE = '/root/clubunio-svs-production/release-gate/prod-release-svs-gate.py'
BASE = Path('/opt/clubunio-owner-sales')
STATE = Path('/var/lib/clubunio-owner-sales')
BACKUP = Path('/opt/clubunio-website-crm/backup.py')
UNITS = ['clubunio-owner-sales.service', 'clubunio-owner-sales.timer']
sha = lambda p: hashlib.sha256(p.read_bytes()).hexdigest()


def main():
    if os.geteuid() != 0 or socket.getfqdn() != 'vps.clubunio.com':
        raise RuntimeError('wrong_owner_host')
    os.umask(0o077)
    home = Path(__file__).resolve().parent
    log = (home / 'install-private.log').open('ab')
    def run(args, timeout=300):
        result = subprocess.run(args, capture_output=True, timeout=timeout)
        if result.returncode:
            log.write(result.stdout + result.stderr); log.flush()
            raise RuntimeError('owner_sales_command_failed:' + args[0])
        return result.stdout
    run(['/usr/bin/python3', GATE, 'authorize', '--ticket', os.environ['CLUBUNIO_SVS_RELEASE_TICKET'],
         '--command-json', json.dumps(['/usr/bin/python3', str(Path(__file__).resolve())])])
    manifest = json.loads((home / 'install-manifest.json').read_text())
    proof = json.loads((home / 'native-proof.json').read_text())
    if not 0 <= time.time() - (home / 'native-proof.json').stat().st_mtime < 3600:
        raise RuntimeError('native_rehearsal_stale')
    for key in ['native_erp', 'company_isolation', 'existing_data_preserved', 'draft_only_initialisation',
                'explicit_approval', 'ambiguous_delivery_not_retried', 'native_pdf',
                'existing_mail_and_scheduler_flags_preserved', 'internal_network', 'private_database']:
        if proof.get(key) is not True:
            raise RuntimeError('native_rehearsal_required:' + key)
    if proof.get('real_smtp_calls') != 0:
        raise RuntimeError('native_real_delivery_forbidden')
    for name, digest in proof['source_hashes'].items():
        if sha(home / name) != digest:
            raise RuntimeError('tested_source_changed')
    image = run(['docker', 'inspect', 'clubunio-erp-prod-backend-1', '--format', '{{.Image}}']).decode().strip()
    if image != proof['image'] or sha(BACKUP) != manifest['website_backup_before']:
        raise RuntimeError('owner_runtime_changed')
    common = Path(manifest['common_config'])
    if sha(common) != manifest['common_config_before']:
        raise RuntimeError('owner_common_config_changed')
    if BASE.exists() or STATE.exists() or any((Path('/etc/systemd/system') / n).exists() for n in UNITS):
        raise RuntimeError('owner_sales_already_installed')
    # There must be no second ERP site sharing this bench-level Server Script switch.
    sites = sorted(p.parent.name for p in common.parent.glob('*/site_config.json'))
    if sites != ['erp.clubunio.com']:
        raise RuntimeError('owner_bench_not_isolated')
    timers = ['clubunio-meta-leads.timer', 'clubunio-website-crm.timer']
    active = [t for t in timers if subprocess.run(['systemctl', 'is-active', '--quiet', t]).returncode == 0]
    before_folder = home / 'before'; before_folder.mkdir(mode=0o700)
    shutil.copy2(common, before_folder / 'common-site-config.json')
    shutil.copy2(BACKUP, before_folder / 'website-backup.py')
    started = False
    try:
        # New website requests remain in their existing durable queue during the short pause.
        for timer in active:
            run(['systemctl', 'stop', timer]); run(['systemctl', 'stop', timer.replace('.timer', '.service')])
        before = native(home, 'before')
        (home / 'erp-before.json').write_text(json.dumps(before, indent=2))
        if not before['mail_muted'] or not before['scheduler_paused']:
            raise RuntimeError('unexpected_global_delivery_flags')
        stat = common.stat()
        temporary = common.with_name('common-site-config.sales-next')
        shutil.copy2(common, temporary)
        temporary.write_bytes((home / 'common-config.next.json').read_bytes())
        os.chown(temporary, stat.st_uid, stat.st_gid); os.replace(temporary, common)
        if sha(common) != manifest['common_config_after']:
            raise RuntimeError('owner_common_config_target_mismatch')
        configuration = native(home, 'setup')
        # Native web workers must load the enabled owner-only Server Script configuration.
        run(['docker', 'restart', 'clubunio-erp-prod-backend-1'])
        for _ in range(30):
            ready = subprocess.run(['docker', 'exec', 'clubunio-erp-prod-backend-1',
                '/home/frappe/frappe-bench/env/bin/python', '-c', 'import frappe'], capture_output=True)
            if ready.returncode == 0:
                break
            time.sleep(1)
        else:
            raise RuntimeError('owner_backend_restart_failed')
        BASE.mkdir(mode=0o700); STATE.mkdir(mode=0o700)
        for name in ['worker.py', 'policy.py', 'engine.py']:
            shutil.copyfile(home / name, BASE / name); (BASE / name).chmod(0o600)
        (BASE / 'deploy-state.json').write_text(json.dumps(dict(company='Clubunio',
            source_commit=manifest['source_commit'], server_scripts_enabled=True,
            global_mail_muted=True, global_scheduler_paused=True)))
        (BASE / 'deploy-state.json').chmod(0o600)
        for name in UNITS:
            dest = Path('/etc/systemd/system') / name
            shutil.copyfile(home / name, dest); dest.chmod(0o644)
        run(['systemd-analyze', 'verify'] + [str(Path('/etc/systemd/system') / n) for n in UNITS])
        run(['systemctl', 'daemon-reload'])
        run(['systemctl', 'enable', '--now', 'clubunio-owner-sales.timer']); started = True
        run(['systemctl', 'start', 'clubunio-owner-sales.service'])
        first = json.loads((STATE / 'health.json').read_text())
        if not first.get('healthy') or first['counters'].get('sent') or first['counters'].get('review'):
            raise RuntimeError('initial_sales_worker_failed_or_unexpected_delivery')
        run(['systemctl', 'start', 'clubunio-owner-sales.service'])
        replay = json.loads((STATE / 'health.json').read_text())
        if not replay.get('healthy') or any(replay['counters'].get(k) for k in ['cases_created', 'drafts_created', 'tasks_created', 'demos_created', 'sent']):
            raise RuntimeError('sales_replay_not_idempotent')
        preservation = native(home, 'after', before)
        temporary = BACKUP.with_suffix('.sales-next')
        shutil.copy2(BACKUP, temporary)
        temporary.write_bytes((home / 'website_backup.py').read_bytes()); os.replace(temporary, BACKUP)
        # Both native ERP data and private code/journal are recoverable through existing encrypted backups.
        run(['systemctl', 'start', 'clubunio-erpnext-backup.service'])
        run(['systemctl', 'start', 'clubunio-website-crm-backup.service'])
        from cryptography.hazmat.primitives.ciphers.aead import AESGCM
        folder = Path('/root/clubunio-backups/website-crm')
        metadata = json.loads((folder / 'latest.json').read_text()); encrypted = (folder / metadata['file']).read_bytes()
        if hashlib.sha256(encrypted).hexdigest() != metadata['sha256']:
            raise RuntimeError('backup_checksum_failed')
        plain = AESGCM(Path('/root/clubunio-backups/erpnext-prod/backup.key').read_bytes()).decrypt(
            encrypted[:12], encrypted[12:], b'clubunio-website-crm-backup-v1')
        with tarfile.open(fileobj=io.BytesIO(plain), mode='r:gz') as archive:
            required = {'runtime', 'outbox', 'meta-runtime', 'meta-outbox', 'owner-sales-runtime', 'owner-sales-state'}
            if not required <= set(archive.getnames()):
                raise RuntimeError('backup_scope_incomplete')
            for name in ['worker.py', 'policy.py', 'engine.py']:
                if archive.extractfile('owner-sales-runtime/' + name).read() != (BASE / name).read_bytes():
                    raise RuntimeError('backup_runtime_mismatch')
        result = dict(installed=True, configuration=configuration, first=first, replay=replay,
            preservation=preservation, backup_verified=True, common_setting_scoped_to_single_owner_site=True,
            native_mail_and_scheduler_remain_muted=True, no_email_approved=True)
        (home / 'installed.json').write_text(json.dumps(result, indent=2)); print(json.dumps(result))
    except Exception:
        if started:
            subprocess.run(['systemctl', 'disable', '--now', 'clubunio-owner-sales.timer'], capture_output=True)
            subprocess.run(['systemctl', 'stop', 'clubunio-owner-sales.service'], capture_output=True)
        # Preserve any new case/mail records, journal, guards and source. Never restore a DB over live data.
        raise
    finally:
        for timer in active:
            run(['systemctl', 'start', timer])
        for timer in active:
            run(['systemctl', 'start', timer.replace('.timer', '.service')])


if __name__ == '__main__':
    main()

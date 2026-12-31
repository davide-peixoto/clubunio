"""Read-only local health for the Meta bridge; no contacts or credentials output."""
import json
from pathlib import Path
import subprocess
import time


def check(base=Path('/opt/clubunio-meta-leads'), state=Path('/var/lib/clubunio-meta-leads'), now=None):
    now = time.time() if now is None else now
    status = json.loads((state / 'health.json').read_text())
    metadata = json.loads((base / 'token-metadata.json').read_text())
    errors = list(status.get('errors', []))
    if not 0 <= now - status.get('checked_at', 0) < 900:
        errors.append('worker_stale')
    if status.get('pending', 0):
        errors.append('pending_delivery')
    deadlines = [metadata.get(k, 0) for k in ['expires_at', 'data_access_expires_at']]
    days = min(((value - now) / 86400 for value in deadlines if value), default=None)
    if days is not None and days <= 0:
        errors.append('credential_expired')
    if days is not None and days < 14:
        errors.append('credential_renewal_due')
    return {'healthy': not errors, 'errors': sorted(set(errors)),
            'renewal_days': round(days, 1) if days is not None else None,
            'pending': status.get('pending', 0), 'checked_at': int(now)}


if __name__ == '__main__':
    try:
        result = check()
        for operation in ['is-active', 'is-enabled']:
            run = subprocess.run(['systemctl', operation, 'clubunio-meta-leads.timer'], capture_output=True)
            if run.returncode:
                result['healthy'] = False
                result['errors'].append('timer_unavailable')
    except Exception:
        result = {'healthy': False, 'errors': ['health_unavailable']}
    print(json.dumps(result))
    raise SystemExit(not result['healthy'])

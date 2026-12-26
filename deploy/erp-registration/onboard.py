"""Production integration: no manual host, client, tenant or redirect input."""
import json
from pathlib import Path
from register import Endpoint, register
from service import service_access, CLIENT

PRIVATE=Path('/etc/clubunio-erp-registration')
PROFILE=PRIVATE/'registrar.json'
STATE=Path('/var/lib/clubunio-erp-registration')


def issue(query,job):
    n=job['tenant']
    if type(n)!=int or not 0<n<10**16 or n in (253,264):
        raise ValueError('private club job required')
    current=query(f"""SELECT j.site FROM clubunio.erp_master_jobs j
        JOIN clubunio.erp_entitlements e ON e.tenant_id=j.tenant_id AND e.generation=j.generation
        JOIN clubunio.platform_admins p ON p.account_id=j.actor AND p.active
        JOIN clubunio.accounts a ON a.id=p.account_id AND a.active AND NOT a.api_only
        WHERE j.tenant_id={n} AND j.phase='building' AND e.enabled AND e.site IS NULL""")
    if not current or current!=job['site']:
        raise ValueError('grant changed')
    for entry in (PRIVATE,PROFILE):
        if entry.resolve()!=entry or entry.stat().st_uid!=0 or entry.stat().st_mode&0o077:
            raise ValueError('registrar file protection')
    key=json.loads(PROFILE.read_text())
    if key['client_id']!=CLIENT:
        raise ValueError('registrar mismatch')
    STATE.mkdir(mode=0o700,exist_ok=True)
    if STATE.resolve()!=STATE or STATE.stat().st_uid!=0 or STATE.stat().st_mode&0o077:
        raise ValueError('registration state protection')
    folder=STATE/str(n)
    folder.mkdir(mode=0o700,exist_ok=True)
    ep=Endpoint()
    token=service_access(ep,CLIENT,key['client_secret'])
    register(ep,token,'prod',n,current,folder)

"""Claim one fresh, platform-approved private site. No public activation."""
import json
import os
import shutil
import subprocess
import socket
from pathlib import Path
from worker import operate

DB='clubunio_prod'
HOME=Path('/var/lib/clubunio-erp-sites')


def query(sql):
    result=subprocess.run(['runuser','-u','postgres','--','psql','-XqAt','-v','ON_ERROR_STOP=1','-d',DB],
                          input=sql.encode(),capture_output=True,check=True,timeout=30)
    return result.stdout.decode().strip()


CLAIM="""WITH next_job AS (
 SELECT j.tenant_id FROM clubunio.erp_master_jobs j
 JOIN clubunio.erp_entitlements e ON j.tenant_id=e.tenant_id AND j.generation=e.generation
 JOIN clubunio.platform_admins p ON p.account_id=j.actor AND p.active
 JOIN clubunio.accounts a ON a.id=p.account_id AND a.active AND NOT a.api_only
 JOIN clubunio.tenants t ON t.id=j.tenant_id AND t.name=j.config->>'legal_name'
 WHERE j.phase='queued' AND e.enabled AND e.site IS NULL AND j.tenant_id<>253
 ORDER BY j.requested_at LIMIT 1 FOR UPDATE OF j,e SKIP LOCKED
) UPDATE clubunio.erp_master_jobs j SET phase='building', updated_at=now()
FROM next_job n WHERE j.tenant_id=n.tenant_id
RETURNING json_build_object('tenant',j.tenant_id,'site',j.site,'profile',j.config);"""


def main():
    if os.getuid()!=0 or socket.getfqdn()!='vps.clubunio.com':
        raise RuntimeError('private production worker only')
    os.umask(0o077)
    if not query("SELECT 1 FROM clubunio.erp_master_jobs WHERE phase='queued' LIMIT 1"):
        return
    available=int(Path('/proc/meminfo').read_text().split('MemAvailable:')[1].split()[0])
    if available<3200000 or shutil.disk_usage('/var/lib/docker').free<18*1024**3:
        raise RuntimeError('Insufficient capacity for isolated tenant')
    raw=query(CLAIM)
    if not raw:
        return
    job=json.loads(raw)
    n=int(job['tenant'])
    result='failed'
    try:
        config=dict(job['profile'],environment='prod',site_uuid=job['site'])
        body=json.dumps(config,ensure_ascii=False).encode()
        operate('prod',n,body,HOME)
        operate('prod',n,body,HOME,'probe')
        from onboard import issue
        issue(query,job)
        result='private'
    finally:
        query(f"UPDATE clubunio.erp_master_jobs SET phase='{result}',updated_at=now() WHERE tenant_id={n} AND phase='building';")


if __name__=='__main__':
    main()

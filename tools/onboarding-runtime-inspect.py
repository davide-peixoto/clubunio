"""Read-only native inventory through short, direct Windows SSH sessions."""
import json, shlex, subprocess

SSH = ['ssh', '-T', '-o', 'BatchMode=yes', '-o', 'ConnectTimeout=12', '-o', 'ControlMaster=no']


def remote(host, code, sudo=False, timeout=90):
    r = subprocess.run(SSH + [host, ('sudo -n ' if sudo else '') + 'python3 -c ' + shlex.quote(code)], capture_output=True, check=True, timeout=timeout)
    return json.loads(r.stdout)


if __name__ == '__main__':
    code = r'''
import json,subprocess,pathlib
def sql(db,q):
 p=subprocess.run(['runuser','-u','postgres','--','psql','-X','-qAt','-v','ON_ERROR_STOP=1','-d',db],input=q.encode(),capture_output=True,check=True)
 return json.loads(p.stdout)
out={}
for env in ['dev','stage','prod']:
 db='clubunio_'+env
 out[env]=sql(db,"select json_build_object('registrations',(select count(*) from clubunio.registrations),'statuses',(select json_agg(x) from (select r.tenant_id,s.workflow_key,count(*) as n,count(*) filter(where r.accepted_at is not null) as accepted from clubunio.registrations r left join clubunio.registration_statuses s on s.tenant_id=r.tenant_id and s.id=r.status_id group by r.tenant_id,s.workflow_key order by 1,2)x),'processes',(select count(*) from clubunio.registration_processes),'policies',(select json_agg(x) from (select tenant_id,enabled,license_required from clubunio.registration_process_policies)x),'migration_count',(select count(*) from clubunio.migrations),'roles',(select json_agg(x) from (select grantee,privilege_type from information_schema.role_table_grants where table_schema='clubunio' and table_name='registration_processes')x))")
p=pathlib.Path('/root/clubunio-releases/representative-tab-20261204/plan.json')
plan=json.loads(p.read_text());out['gate']={k:plan[k] for k in ['snapshot_dir','expected_runtime']}
latest=sorted(pathlib.Path('/root/clubunio-svs-production/runs').glob('*/source/manifest.json'),key=lambda p:p.stat().st_mtime,reverse=True)[:3]
out['snapshots']=[{'path':str(p.parent),'completed_utc':json.loads(p.read_text()).get('completed_utc')}for p in latest]
print(json.dumps(out))
'''
    print(json.dumps(remote('root@vps.clubunio.com', code), indent=2))

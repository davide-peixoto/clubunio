"""Target-local, bound representative/registration migration. Aggregate stdout; private previews stay on VPS."""
import hashlib,json,os,socket,subprocess,sys
from pathlib import Path

def main():
    assert os.geteuid()==0 and socket.getfqdn()=='vps.clubunio.com'
    assert len(sys.argv)==2 and sys.argv[1]in['stage','prod'];env=sys.argv[1]
    root=Path('/home/runcloud/webapps/ClubUnio'+env.capitalize());home=Path('/root/clubunio-releases/pending-'+env+'-20261202');php='/RunCloud/Packages/php83rc/bin/php';user='clubunio-'+env
    assert json.loads((home/'code-installed.json').read_text())['target']==env
    scopes={'stage':[(1,20,4),(3,20,12)],'prod':[(12,106,15)]}[env]
    os.umask(0o077);private=home/'data-migration';private.mkdir(mode=0o700,exist_ok=True)
    def cli(args):
        r=subprocess.run(['runuser','-u',user,'--',php,'artisan',*args],cwd=root,capture_output=True,text=True)
        if r.returncode:
            (private/'failure.log').write_text(r.stdout+r.stderr);raise RuntimeError('Target migration failed; private details retained')
        lines=[line for line in r.stdout.splitlines()if line.startswith('{')];assert len(lines)==1
        return json.loads(lines[0])
    def save(name,data):
        p=private/name;assert not p.exists(), 'Existing migration evidence must be reviewed';p.write_text(json.dumps(data,indent=2))
    results=[]
    for tenant,actor,status in scopes:
        # Operators were resolved on this target from the authorised user's existing admin membership.
        if status is not None:
            args=['clubunio:remediate-billing-reviews',str(tenant),str(actor),str(status)]
            preview=cli(args);status_path=str(tenant)+('-status-verify.json' if (private/(str(tenant)+'-status-preview.json')).exists() else '-status-preview.json');save(status_path,preview)
            if preview['status_change_needed']:
                result=cli(args+['--apply','--plan-hash='+preview['plan_hash']]);save(str(tenant)+'-status-applied.json',result)
        after=0;totals={};pages=0
        while True:
            args=['clubunio:legacy-billing-recipients',str(tenant),str(actor),'--after='+str(after),'--limit=100']
            plan=cli(args);pages+=1;assert pages<=101 and plan['tenant_id']==tenant and not plan['counts']['conflict']
            save(f'{tenant}-page-{pages}-preview.json',plan)
            if plan['rows']:
                result=cli(args+['--apply','--plan-hash='+plan['plan_hash']]);save(f'{tenant}-page-{pages}-applied.json',result)
                for key,value in result['counts'].items():totals[key]=totals.get(key,0)+value
            if not plan['has_more']:break
            assert plan['next_after_id']>after;after=plan['next_after_id']
        verification={};after=0
        while True:
            plan=cli(['clubunio:legacy-billing-recipients',str(tenant),str(actor),'--after='+str(after),'--limit=100'])
            assert not any(plan['counts'][key]for key in ['self','copy','reuse','review','conflict'])
            for key,value in plan['counts'].items():verification[key]=verification.get(key,0)+value
            if not plan['has_more']:break
            assert plan['next_after_id']>after;after=plan['next_after_id']
        args=['clubunio:migrate-registration-representatives',str(tenant),str(actor)]
        preview=cli(args);save(str(tenant)+'-registrations-preview.json',preview)
        applied=cli(args+['--apply','--plan-hash='+preview['plan_hash']]);save(str(tenant)+'-registrations-applied.json',applied)
        verify=cli(args);assert verify['counts']['converted']==0 and verify['counts']['review']==0
        result={'tenant_id':tenant,'actor_id':actor,'pages':pages,'member_counts':totals,'member_verify':verification,'registrations_applied':applied['counts'],'registrations_verify':verify['counts']};results.append(result);print(json.dumps(result),flush=True)
    (home/'data-migration-complete.json').write_text(json.dumps({'target':env,'results':results,'external_calls':False,'login_grants':False},indent=2))
if __name__=='__main__':main()

"""Prepare exact native variants and additive owner DDL; no application submission or delivery."""
import base64, hashlib, json, pathlib, runpy, shlex, subprocess, sys, tempfile, uuid
import onboarding_native_variants

ROOT=pathlib.Path(__file__).resolve().parents[1]
remote=runpy.run_path(str(ROOT/'tools/onboarding-runtime-inspect.py'))['remote']
SSH=['ssh','-T','-o','BatchMode=yes','-o','ConnectTimeout=12','-o','ControlMaster=no']
WORK=ROOT/'storage/app/private/registration-onboarding-20261204'
HOME='/root/clubunio-releases/registration-onboarding-20261204'
COHORT={'dev':[4],'stage':[1,3],'prod':[12]}
CURRENT={'app/ClubUnio/Resources/RegistrationResource.php','app/ClubUnio/Services/RegistrationApplicantService.php','app/ClubUnio/Services/RegistrationProcessService.php','app/ClubUnio/Services/AdmissionContributionService.php','app/ClubUnio/Services/TestOutboxDispatcher.php','app/ClubUnio/Models/RegistrationProcess.php','config/clubunio-registration-onboarding.php','database/clubunio/2026_12_04_000600_registration_applicant_invitations.php','database/clubunio/2026_12_04_000610_registration_completion.php','lang/de/registration_onboarding.php','lang/en/registration_onboarding.php','resources/views/clubunio/registration-process.blade.php','tools/registration-onboarding-native-qa.php'}
# Reviewed pre-baseline variant differs only in obsolete invitation/login coupling.
REVIEWED_NATIVE={'app/ClubUnio/Http/PlatformOidcController.php':{'7b33b3662c1ddd103e78fbea8c00bdf4e739c1a503970267443f270b5a188d5e'}}
NAMES=[
 'app/ClubUnio/Http/PlatformOidcController.php','app/ClubUnio/Http/PublicWebController.php','app/ClubUnio/Http/RequireStrongWebSession.php','app/ClubUnio/Http/RegistrationApplicantController.php',
 'app/ClubUnio/Mobile/MobileIdentityChallenges.php','app/ClubUnio/Mobile/MobilePublicIntake.php',
 'app/ClubUnio/Resources/RegistrationResource.php','app/ClubUnio/Resources/RegistrationApplicantActions.php',
 'app/ClubUnio/Services/KeycloakMigrationGateway.php','app/ClubUnio/Services/RegistrationApplicantService.php','app/ClubUnio/Services/RegistrationProcessService.php','app/ClubUnio/Services/AdmissionContributionService.php','app/ClubUnio/Services/TestOutboxDispatcher.php',
 'app/ClubUnio/Models/RegistrationProcess.php','app/Console/Commands/DispatchRegistrationApplicantInvitations.php',
 'config/clubunio-registration-onboarding.php','database/clubunio/2026_12_04_000600_registration_applicant_invitations.php','database/clubunio/2026_12_04_000610_registration_completion.php',
 'lang/de/registration_onboarding.php','lang/en/registration_onboarding.php',
 'resources/views/clubunio/public/registration.blade.php','resources/views/clubunio/applicant-status.blade.php','resources/views/clubunio/registration-applicant-invitations.blade.php','resources/views/clubunio/registration-process.blade.php',
 'routes/clubunio-platform.php','routes/console.php','tools/registration-onboarding-native-qa.php']

def sha(b):return hashlib.sha256(b).hexdigest()
def git(ref,n):
 r=subprocess.run(['git','show',ref+':'+n],capture_output=True,cwd=ROOT)
 return None if r.returncode else r.stdout.replace(b'\r\n',b'\n').replace(b'clubora.',b'clubunio.')
def php(code):return subprocess.check_output(['C:/xampp/php/php.exe','-r',code],cwd=ROOT)
def upload(path,dest,host='root@vps.clubunio.com'):
 subprocess.run(['scp','-q',str(path),host+':'+dest],capture_output=True,check=True,timeout=90)

def prepare(env):
 WORK.mkdir(parents=True,exist_ok=True)
 dev=env=='dev'; host='admin@svs-pi-server' if dev else 'root@vps.clubunio.com'
 root='/var/www/svs-laravel/current' if dev else '/home/runcloud/webapps/ClubUnio'+env.capitalize()
 code="from pathlib import Path;import json,base64,hashlib;r=Path("+repr(root)+");print(json.dumps({'root':str(r.resolve()),'files':{n:base64.b64encode((r/n).read_bytes()).decode() if (r/n).is_file() else None for n in "+repr(NAMES)+"},'protected':{n:hashlib.sha256((r/n).read_bytes()).hexdigest() if (r/n).is_file() else None for n in ['.env','bootstrap/cache/config.php','.env.postgresql.local','composer.lock']}}))"
 native=remote(host,code,dev); files={}; before={};commit=subprocess.check_output(['git','rev-parse','HEAD'],cwd=ROOT).decode().strip()
 for n in NAMES:
  old=base64.b64decode(native['files'][n])if native['files'][n]is not None else None
  before[n]=sha(old)if old is not None else None
  new=git(commit if n in CURRENT else 'f4584181',n);base=git('ccfcf652',n);assert new is not None,'Uncommitted release source: '+n
  if old is not None and sha(old)in REVIEWED_NATIVE.get(n,set()):base=old
  if n=='app/ClubUnio/Http/PlatformOidcController.php' and old is not None and sha(old)==onboarding_native_variants.STAGE:
   out=onboarding_native_variants.adapt(old,new)
  elif n=='app/ClubUnio/Http/RequireStrongWebSession.php' and old is not None and sha(old)==onboarding_native_variants.WEB:
   out=onboarding_native_variants.web(old)
  elif base is None:
   assert old is None or old.replace(b'\r\n',b'\n')==new,'Unexpected pre-existing new file: '+n
   out=new
  else:
   assert old is not None,'Missing native file: '+n
   with tempfile.TemporaryDirectory()as d:
    paths=[pathlib.Path(d)/x for x in ['native','base','feature']]
    for p,b in zip(paths,[old.replace(b'\r\n',b'\n'),base,new]):p.write_bytes(b)
    result=subprocess.run(['git','merge-file','--stdout',*map(str,paths)],capture_output=True,cwd=ROOT)
    if result.returncode:
     for label,p in zip(['native','base','feature'],paths):(WORK/(env+'-'+pathlib.Path(n).name+'.'+label)).write_bytes(p.read_bytes())
     (WORK/(env+'-'+pathlib.Path(n).name+'.conflict')).write_bytes(result.stdout)
     raise RuntimeError('Review native conflict: '+n)
    out=result.stdout
  files[n]=base64.b64encode(out).decode()
 ids=','.join(map(str,COHORT[env]))
 query="select json_build_object('r', (select md5(coalesce(string_agg(to_jsonb(r)::text,'' order by id),'')) from clubunio.registrations r where tenant_id in ("+ids+")), 'p',(select md5(coalesce(string_agg(to_jsonb(p)::text,'' order by id),''))from clubunio.registration_processes p where tenant_id in ("+ids+")))"
 inventory=remote('root@vps.clubunio.com',"import subprocess,json;p=subprocess.run(['runuser','-u','postgres','--','psql','-X','-qAt','-d',"+repr('clubunio_'+env)+"],input="+repr(query.encode())+",capture_output=True,check=True);print(p.stdout.decode())")
 migrations=['2026_12_04_000600_registration_applicant_invitations','2026_12_04_000610_registration_completion']
 sql="BEGIN;\nSET LOCAL lock_timeout='10s';\nDO $$ BEGIN IF current_database()<>'clubunio_"+env+"' OR current_user<>'postgres' THEN RAISE EXCEPTION 'Wrong migration target'; END IF; END $$;\n"
 sql=sql.replace('BEGIN;\n','BEGIN;\nSET TRANSACTION ISOLATION LEVEL REPEATABLE READ;\n',1)
 preserve="SELECT md5(coalesce(string_agg(to_jsonb(t)::text,'' ORDER BY to_jsonb(t)::text),'')) FROM clubunio.%I t"
 sql+="CREATE TEMP TABLE onboarding_preservation(name text PRIMARY KEY,value text) ON COMMIT DROP;\nDO $$ DECLARE r record; h text; BEGIN FOR r IN SELECT tablename FROM pg_tables WHERE schemaname='clubunio' AND tablename NOT IN ('migrations','registration_processes','registration_process_policies','registration_process_options') LOOP EXECUTE format($q$"+preserve+"$q$,r.tablename) INTO h; INSERT INTO onboarding_preservation VALUES(r.tablename,h); END LOOP; END $$;\n"
 sql+="SELECT id FROM clubunio.tenants WHERE id IN ("+ids+") ORDER BY id FOR UPDATE;\n"
 for name in migrations:
  ddl=php('require "vendor/autoload.php"; $m=require "database/clubunio/'+name+'.php";echo $m->sql();').decode().replace('clubora.','clubunio.')
  sql+="DO $$ BEGIN IF NOT EXISTS(SELECT 1 FROM clubunio.migrations WHERE migration='"+name+"') THEN\n"+ddl+"\nINSERT INTO clubunio.migrations(migration,batch) SELECT '"+name+"',coalesce(max(batch),0)+1 FROM clubunio.migrations; END IF; END $$;\n"
 sql+="REVOKE ALL ON clubunio.registration_applicant_invitations FROM PUBLIC; DO $$ BEGIN EXECUTE format('GRANT SELECT,INSERT,UPDATE,DELETE ON clubunio.registration_applicant_invitations TO %I','clubunio_' || '"+env+"_app'); EXECUTE format('GRANT USAGE,SELECT ON SEQUENCE clubunio.registration_applicant_invitations_id_seq TO %I','clubunio_' || '"+env+"_app'); END $$; GRANT SELECT ON clubunio.registration_applicant_invitations TO userunio;\n"
 sql+="DO $$ BEGIN IF (SELECT md5(coalesce(string_agg(to_jsonb(r)::text,'' order by id),'')) FROM clubunio.registrations r WHERE tenant_id IN ("+ids+")) <> '"+inventory['r']+"' THEN RAISE EXCEPTION 'Concurrent registration change'; END IF; IF EXISTS(SELECT 1 FROM clubunio.registrations r LEFT JOIN clubunio.registration_statuses s ON s.tenant_id=r.tenant_id AND s.id=r.status_id WHERE r.tenant_id IN ("+ids+") AND (s.workflow_key IS NULL OR s.workflow_key NOT IN ('submitted','review','trial','pool','accepted','rejected','withdrawn'))) THEN RAISE EXCEPTION 'Unmapped registration status'; END IF; END $$;\n"
 sql+="INSERT INTO clubunio.registration_process_policies(tenant_id,enabled,license_required) SELECT id,true,true FROM clubunio.tenants WHERE id IN ("+ids+") ON CONFLICT(tenant_id) DO UPDATE SET enabled=true,revision=clubunio.registration_process_policies.revision+1 WHERE NOT clubunio.registration_process_policies.enabled;\n"
 labels={lang:json.loads(php('echo json_encode(require "lang/'+lang+'/registration_process.php");'))for lang in ['de','en']}
 for category in ['stage','license','consent','trial','feedback']:
  for order,(code,de)in enumerate(labels['de'][category].items()):
   en=labels['en'][category][code];q=lambda x:"'"+x.replace("'","''")+"'"
   sql+="INSERT INTO clubunio.registration_process_options(tenant_id,category,code,name_de,name_en,color,sort_order) SELECT id,"+','.join(map(q,[category,code,de,en,'success'if code in ['accepted','confirmed']else'info']))+","+str(order)+" FROM clubunio.tenants WHERE id IN ("+ids+") ON CONFLICT(tenant_id,category,code) DO NOTHING;\n"
 sql+="INSERT INTO clubunio.registration_processes(tenant_id,registration_id,stage,member_id,season_id,accepted_at,completed_at,completion_source) SELECT r.tenant_id,r.id,CASE WHEN r.accepted_at IS NOT NULL OR s.workflow_key='accepted' THEN 'accepted' WHEN s.workflow_key='review' THEN 'sport_review' ELSE s.workflow_key END,r.member_id,ts.season_id,r.accepted_at,CASE WHEN r.accepted_at IS NOT NULL OR s.workflow_key='accepted' THEN now() END,CASE WHEN r.accepted_at IS NOT NULL OR s.workflow_key='accepted' THEN 'historical_accepted' END FROM clubunio.registrations r JOIN clubunio.registration_statuses s ON s.tenant_id=r.tenant_id AND s.id=r.status_id LEFT JOIN clubunio.team_seasons ts ON ts.tenant_id=r.tenant_id AND ts.id=r.team_season_id WHERE r.tenant_id IN ("+ids+") ORDER BY r.id ON CONFLICT(tenant_id,registration_id) DO NOTHING;\n"
 sql+="UPDATE clubunio.registration_processes p SET stage='accepted',completed_at=now(),completion_source='historical_accepted',revision=p.revision+1 FROM clubunio.registrations r JOIN clubunio.registration_statuses s ON s.tenant_id=r.tenant_id AND s.id=r.status_id WHERE p.tenant_id=r.tenant_id AND p.registration_id=r.id AND r.tenant_id IN ("+ids+") AND (r.accepted_at IS NOT NULL OR s.workflow_key='accepted') AND p.completed_at IS NULL;\n"
 sql+="DO $$ DECLARE r record; h text; BEGIN FOR r IN SELECT * FROM onboarding_preservation LOOP EXECUTE format($q$"+preserve+"$q$,r.name) INTO h; IF h IS DISTINCT FROM r.value THEN RAISE EXCEPTION 'Unexpected native mutation: %',r.name; END IF; END LOOP; END $$;\nCOMMIT;\n"
 ddlfile=WORK/(env+'-migration.sql');ddlfile.write_bytes(sql.encode('utf-8'))
 payload={'target':env,'root':native['root'],'source_commit':commit,'tenant_ids':COHORT[env],'files':files,'before':before,'protected':native['protected'],'registration_fingerprint':inventory['r'],'ddl_sha256':sha(ddlfile.read_bytes())}
 path=WORK/(env+'-payload.json');path.write_text(json.dumps(payload),encoding='utf-8')
 remote('root@vps.clubunio.com',"from pathlib import Path;import json;p=Path("+repr(HOME)+");p.mkdir(mode=0o700,exist_ok=True);print('{}')")
 for local,name in [(path,env+'-payload.json'),(ddlfile,env+'-migration.sql'),(ROOT/'deploy/registration-onboarding-owner.py','owner.py')]:upload(local,HOME+'/'+name)
 if dev:
  for local,name in [(path,'dev-payload.json'),(ROOT/'deploy/registration-onboarding-owner.py','owner.py')]:upload(local,'/tmp/onboarding-'+name,host)
 print(json.dumps({'target':env,'files':len(files),'payload_sha256':sha(path.read_bytes()),'ddl_sha256':sha(ddlfile.read_bytes())}))

if __name__=='__main__':
 assert len(sys.argv)==3 and sys.argv[1]in COHORT and sys.argv[2]=='prepare'
 prepare(sys.argv[1])

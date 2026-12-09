"""Prepare a reviewed additive PROD billing package without enabling external transfers."""
import base64,hashlib,json,pathlib,runpy,subprocess,tempfile,sys
ROOT=pathlib.Path(__file__).resolve().parents[1]
remote=runpy.run_path(str(ROOT/'tools/onboarding-runtime-inspect.py'))['remote']
HOME='/root/clubunio-releases/agent-billing-prod-20261204'
WORK=ROOT/'storage/framework/testing/agent-billing-prod-20261204';WORK.mkdir(parents=True,exist_ok=True)
NAMES=['app/ClubUnio/Assistant/'+n+'.php'for n in ['AssistantActionTools','AssistantReadTools','AssistantProvider','AssistantContributionTools','AssistantInvoiceBexioTools','AssistantBexioEnvironment','AssistantBexioTransfer']]+['app/ClubUnio/Services/'+n+'.php'for n in ['AccountingProvider','BexioInvoiceVerification','BexioDispatchTrialService','BexioInvoiceTransferService']]+['lang/de.json','lang/en.json','lang/de/assistant_billing.php','lang/en/assistant_billing.php','lang/de/assistant_bexio.php','lang/en/assistant_bexio.php','database/clubunio/2026_12_04_090000_assistant_bexio_transfers.php','tools/agent-billing-native-qa.php']
mode=sys.argv[1];assert mode in ['prepare','make','inspect','seal','apply']
if mode=='prepare':
 commit=subprocess.check_output(['git','rev-parse','HEAD']).decode().strip()
 native=remote('root@vps.clubunio.com',"import pathlib,json,base64;r=pathlib.Path('/home/runcloud/webapps/ClubUnioProd');print(json.dumps({n:base64.b64encode((r/n).read_bytes()).decode()if(r/n).is_file()else None for n in "+repr(NAMES)+"}))")
 def git(ref,n):
  p=subprocess.run(['git','show',ref+':'+n],capture_output=True);return None if p.returncode else p.stdout.replace(b'\r\n',b'\n').replace(b'clubora.',b'clubunio.')
 files={};before={}
 for n in NAMES:
  old=base64.b64decode(native[n])if native[n]is not None else None;before[n]=hashlib.sha256(old).hexdigest()if old is not None else None
  base=git('108261ad^',n);new=git(commit,n);assert new is not None,'Uncommitted source: '+n
  if n in ['lang/de.json','lang/en.json']:
   current=json.loads(old);original=json.loads(base);changed=json.loads(new)
   for k,v in changed.items():
    if original.get(k)!=v:assert k not in current or current[k]==v,'Translation conflict';current[k]=v
   result=(json.dumps(current,ensure_ascii=False,indent=4)+'\n').encode()
  elif base is None:
   assert old is None or old.replace(b'\r\n',b'\n')==new,'Unexpected new native file: '+n
   result=new
  else:
   assert old is not None
   with tempfile.TemporaryDirectory()as temp:
    paths=[pathlib.Path(temp)/x for x in ['native','base','feature']]
    for p,b in zip(paths,[old.replace(b'\r\n',b'\n'),base,new]):p.write_bytes(b)
    r=subprocess.run(['git','merge-file','--stdout',*map(str,paths)],capture_output=True)
    if r.returncode:(WORK/(pathlib.Path(n).name+'.conflict')).write_bytes(r.stdout);raise RuntimeError('Review merge conflict: '+n)
    result=r.stdout
  files[n]=base64.b64encode(result).decode()
 migration=base64.b64decode(files['database/clubunio/2026_12_04_090000_assistant_bexio_transfers.php']).decode()
 ddl=migration.split('->statement("',1)[1].split('");',1)[0]
 assert ddl.startswith('CREATE TABLE clubunio.assistant_bexio_transfers')and ddl.count('CREATE TABLE ')==1
 sql="BEGIN;\nSET TRANSACTION ISOLATION LEVEL REPEATABLE READ;\nSET LOCAL lock_timeout='10s';\nDO $$ BEGIN IF current_database()<>'clubunio_prod' OR current_user<>'postgres' THEN RAISE EXCEPTION 'Wrong target'; END IF; END $$;\n"
 sql+="CREATE TEMP TABLE billing_preservation(name text PRIMARY KEY,value text) ON COMMIT DROP;\nDO $$ DECLARE r record; h text; BEGIN FOR r IN SELECT tablename FROM pg_tables WHERE schemaname='clubunio' AND tablename<>'migrations' LOOP EXECUTE format('SELECT md5(coalesce(string_agg(to_jsonb(t)::text,chr(10) ORDER BY to_jsonb(t)::text),chr(0))) FROM clubunio.%I t',r.tablename) INTO h; INSERT INTO billing_preservation VALUES(r.tablename,h); END LOOP; END $$;\n"
 # Empty aggregate must be a text literal; PostgreSQL does not allow NUL text.
 sql=sql.replace('chr(0)',"''")
 sql+=ddl+";\nALTER TABLE clubunio.assistant_bexio_transfers OWNER TO userunio;\nREVOKE ALL ON clubunio.assistant_bexio_transfers FROM PUBLIC;\nDO $$ BEGIN EXECUTE format('GRANT SELECT,INSERT,UPDATE ON clubunio.assistant_bexio_transfers TO %I','clubunio_' || 'prod_app'); EXECUTE format('REVOKE DELETE,TRUNCATE ON clubunio.assistant_bexio_transfers FROM %I','clubunio_' || 'prod_app'); EXECUTE format('GRANT USAGE,SELECT ON SEQUENCE clubunio.assistant_bexio_transfers_id_seq TO %I','clubunio_' || 'prod_app'); END $$;\n"
 sql+="INSERT INTO clubunio.migrations(migration,batch)SELECT '2026_12_04_090000_assistant_bexio_transfers',coalesce(max(batch),0)+1 FROM clubunio.migrations;\n"
 sql+="DO $$ DECLARE r record; h text; BEGIN FOR r IN SELECT * FROM billing_preservation LOOP EXECUTE format('SELECT md5(coalesce(string_agg(to_jsonb(t)::text,chr(10) ORDER BY to_jsonb(t)::text),\'\')) FROM clubunio.%I t',r.name) INTO h; IF h<>r.value THEN RAISE EXCEPTION 'Business data changed'; END IF; END LOOP; IF EXISTS(SELECT 1 FROM clubunio.assistant_bexio_transfers)THEN RAISE EXCEPTION 'Unexpected ledger data'; END IF; END $$;\nCOMMIT;\n"
 # Dollar quoting avoids nested SQL literal escaping in the preservation probes.
 sql=sql.replace("format('SELECT md5(coalesce(string_agg(to_jsonb(t)::text,chr(10) ORDER BY to_jsonb(t)::text),'')) FROM clubunio.%I t',", "format($q$SELECT md5(coalesce(string_agg(to_jsonb(t)::text,chr(10) ORDER BY to_jsonb(t)::text),'')) FROM clubunio.%I t$q$,")
 ddlpath=WORK/'migration.sql';ddlpath.write_text(sql)
 p=WORK/'payload.json';p.write_text(json.dumps({'target':'prod','source_commit':commit,'files':files,'before':before,'ddl_sha256':hashlib.sha256(ddlpath.read_bytes()).hexdigest()}))
 remote('root@vps.clubunio.com','import pathlib,json;p=pathlib.Path('+repr(HOME)+');p.mkdir(parents=True,exist_ok=True,mode=0o700);print(json.dumps(True))')
 for local,name in [(p,'payload.json'),(ddlpath,'migration.sql'),(ROOT/'deploy/agent-billing-prod-owner.py','owner.py')]:subprocess.run(['scp','-q',str(local),'root@vps.clubunio.com:'+HOME+'/'+name],capture_output=True,check=True)
 print(json.dumps({'prepared':True,'files':len(files),'source_commit':commit}));sys.exit(0)
if mode=='make':
 code=r'''
import pathlib,json,hashlib,uuid,datetime,base64
h=pathlib.Path(HOME);r=pathlib.Path('/root/clubunio-svs-production');app=pathlib.Path('/home/runcloud/webapps/ClubUnioProd')
def sha(p):return hashlib.sha256(p.read_bytes()).hexdigest()
p=h/'payload.json';m=json.loads(p.read_text());ddl=h/'migration.sql';assert sha(ddl)==m['ddl_sha256'];copy=h/'copy-migration.sql';copy.write_text(ddl.read_text().replace('clubunio_prod','__CLUBUNIO_REHEARSAL_DATABASE__'))
runtime=json.loads((r/'runtime-files.json').read_text());assert all(sha(app/n)==v for n,v in runtime.items()),'Unreviewed runtime drift';assert all((sha(app/n)if(app/n).exists()else None)==v for n,v in m['before'].items()),'Concurrent source change'
snapshots=sorted((r/'runs').glob('*/source/manifest.json'),key=lambda p:p.stat().st_mtime,reverse=True);snapshot=next(p for p in snapshots if(datetime.datetime.now(datetime.timezone.utc)-datetime.datetime.fromisoformat(json.loads(p.read_text())['completed_utc'])).total_seconds()<10800)
owner=h/'owner.py';gate=r/'release-gate/prod-release-svs-gate.py';expected={n:hashlib.sha256(base64.b64decode(m['files'][n])).hexdigest()if n in m['files']else v for n,v in runtime.items()}
plan={'version':1,'release_id':uuid.uuid4().hex,'source_commit':m['source_commit'],'gate_sha256':sha(gate),'target':'clubunio_prod','direction':'phpmaker_prod_to_clubunio_prod','snapshot_dir':str(snapshot.parent),'migration_sql':str(copy),'migration_live_sql':str(ddl),'artifacts':{str(f):sha(f)for f in [owner,p,ddl,copy]},'expected_runtime':expected,'commands':[['/usr/bin/python3',str(owner),'prod',str(p),sha(p)]]};(h/'plan.json').write_text(json.dumps(plan,indent=2));print(json.dumps({'prepared':True,'release_id':plan['release_id']}))
'''
else:
 code=r'''
import pathlib,json,subprocess
h=pathlib.Path(HOME);mode=MODE
if mode=='seal':
 result=json.loads((h/'gate-inspect.json').read_text());p=pathlib.Path(result['private_proof']);before=json.loads((p.parent/'schema-before.json').read_text());after=json.loads((p.parent/'schema-candidate.json').read_text());assert len(after['migrations'])==len(before['migrations'])+1
 old={(r['table_name'],r['column_name'])for r in before['columns']};new={(r['table_name'],r['column_name'])for r in after['columns']};assert{t for t,c in new-old}=={'assistant_bexio_transfers'};assert old<=new
 plan=json.loads((h/'plan.json').read_text());plan['expected_schema_sha256']=result['schema_sha256'];(h/'plan.json').write_text(json.dumps(plan,indent=2));print(json.dumps({'sealed':True,'schema_sha256':result['schema_sha256'],'migrations':len(after['migrations'])}));raise SystemExit(0)
r=subprocess.run(['/usr/bin/python3','/root/clubunio-svs-production/release-gate/prod-release-svs-gate.py',mode,'--plan',str(h/'plan.json')],capture_output=True);(h/('gate-'+mode+'-private.log')).write_bytes(r.stdout+r.stderr);assert r.returncode==0,'Gate stopped; private diagnostics retained';result=json.loads(r.stdout);(h/('gate-'+mode+'.json')).write_text(json.dumps(result,indent=2));print(json.dumps(result))
'''
result=remote('root@vps.clubunio.com',code.replace('HOME',repr(HOME)).replace('MODE',repr(mode)),timeout=1800)
out=ROOT/'deploy/evidence/agent-billing-prod-20261204';out.mkdir(parents=True,exist_ok=True);(out/(mode+'.json')).write_text(json.dumps(result,indent=2)+'\n');print(json.dumps(result))

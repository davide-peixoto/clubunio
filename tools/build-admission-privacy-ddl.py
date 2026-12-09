"""Exact additive DDL plus SVS-only initial policy/options/templates, no legacy-case conversion."""
import pathlib,json,subprocess,sys,re
ROOT=pathlib.Path(__file__).resolve().parents[1]
MIGRATIONS=['2026_12_03_020000_registration_process','2026_12_03_020010_admission_contributions','2026_12_03_020020_admission_invoice_snapshots','2026_12_03_030000_account_privacy']
def main():
 env=sys.argv[1];assert env in ['dev','stage','prod'];names=MIGRATIONS[-1:]if env=='dev'else MIGRATIONS
 script='require "vendor/autoload.php";$m=[];foreach('+json.dumps(names)+'as$n){$x=require "database/clubunio/".$n.".php";$m[$n]=$x->sql();}$d=require "lang/de/registration_process.php";$e=require "lang/en/registration_process.php";$en=require "lang/message-templates/en.php";echo json_encode([$m,$d,$e,$en],JSON_THROW_ON_ERROR);'
 values=json.loads(subprocess.check_output(['php','-r',script]));m,de,en,catalog=values
 sql="BEGIN;\nDO $$ BEGIN IF current_database()<>'clubunio_"+env+"' THEN RAISE EXCEPTION 'Unexpected release database'; END IF; END $$;\n"
 tables=[]
 for n in names:
  text=m[n].replace('clubora.','clubunio.');sql+=text+'\n';tables+=re.findall(r'CREATE TABLE (clubunio\.\w+)',text)
 for table in tables:
  grants='SELECT,INSERT' if table.endswith(('admission_invoice_snapshots','account_deletion_requests')) else 'SELECT,INSERT,UPDATE'
  # Admission workflow tables retain their existing service DELETE capability; privacy decisions do not.
  if env!='dev' and not table.endswith(('admission_invoice_snapshots','account_deletion_requests','chat_parental_consents')):grants+=',DELETE'
  sql+='REVOKE ALL ON '+table+' FROM PUBLIC;\nGRANT '+grants+' ON '+table+' TO clubunio_'+env+'_app;\n'
  if table not in ['clubunio.account_deletion_requests','clubunio.chat_parental_consents']:sql+='GRANT USAGE,SELECT ON SEQUENCE '+table+'_id_seq TO clubunio_'+env+'_app;\n'
  sql+='' if not table.endswith('admission_invoice_snapshots') else 'REVOKE UPDATE,DELETE ON '+table+' FROM clubunio_'+env+'_app;\n'
 for n in names:sql+="INSERT INTO clubunio.migrations(migration,batch) SELECT '"+n+"',coalesce(max(batch),0)+1 FROM clubunio.migrations;\n"
 def q(v):return "'"+str(v).replace("'","''")+"'"
 if env!='dev':
  actor={'stage':20,'prod':106}[env]
  sql+="DO $$ BEGIN IF NOT EXISTS (SELECT 1 FROM clubunio.tenants t JOIN clubunio.tenant_accounts ta ON ta.tenant_id=t.id JOIN clubunio.accounts a ON a.id=ta.account_id WHERE t.slug='sv-sissach' AND a.id="+str(actor)+" AND a.active AND NOT a.api_only AND ta.role IN ('admin','office')) THEN RAISE EXCEPTION 'Verified SVS release actor missing'; END IF; END $$;\n"
  sql+="INSERT INTO clubunio.registration_process_policies(tenant_id,enabled,license_required) SELECT id,true,true FROM clubunio.tenants WHERE slug='sv-sissach';\n"
  for category in ['stage','license','consent','trial','feedback']:
   for order,(code,label)in enumerate(de[category].items()):
    color='success'if code in ['accepted','confirmed','attended','recommend']else'danger'if code in ['rejected','declined','decline']else'warning'if code in ['pool','needs_info','absent']else'info'
    row=','.join(q(v)for v in [category,code,label,en[category][code],color])+','+str(order)
    sql+="INSERT INTO clubunio.registration_process_options(tenant_id,category,code,name_de,name_en,color,sort_order) SELECT id,"+row+" FROM clubunio.tenants WHERE slug='sv-sissach';\n"
  for language,locale in [('de','de-CH'),('en','en-GB')]:
   for code,data in de['message'].items():
    event='registration.process.'+code;title,body=(data['title'],data['body'])if language=='de'else(catalog[event][1],catalog[event][2])
    sql+="WITH inserted AS (INSERT INTO clubunio.message_templates(tenant_id,event_key,channel,locale,title,body,active,revision,created_at,updated_at) SELECT t.id,"+','.join(q(v)for v in [event,'push',locale,title,body])+",COALESCE((SELECT active FROM clubunio.message_templates mt WHERE mt.tenant_id=t.id AND mt.event_key="+q(event)+" AND mt.channel='push' AND mt.locale='de-CH'),true),1,now(),now() FROM clubunio.tenants t WHERE t.slug='sv-sissach' ON CONFLICT(tenant_id,event_key,channel,locale) DO NOTHING RETURNING *) INSERT INTO clubunio.message_template_revisions(tenant_id,template_id,revision,title,body,active,actor_id) SELECT tenant_id,id,revision,title,body,active,NULL FROM inserted;\n"
  sql+="INSERT INTO clubunio.object_changes(tenant_id,actor_id,object_type,object_id,after_value) SELECT tenant_id,"+str(actor)+",'registration_process_policies',id,'{\"enabled\":true,\"license_required\":true,\"release\":\"admission-privacy-20261203\"}' FROM clubunio.registration_process_policies WHERE tenant_id=(SELECT id FROM clubunio.tenants WHERE slug='sv-sissach');\n"
 # A rehearsal has a different database name but uses the same existing application role.
 # Keep role construction separate from the current_database() fence; no cross-database SQL.
 if env=='prod':
  lines=[]
  for line in sql.splitlines():
   if 'clubunio_prod_app' in line:
    command=line.rstrip(';').replace('clubunio_prod_app','%I').replace("'","''")
    line="DO $role$ BEGIN EXECUTE format('"+command+"','clubunio_'||'prod'||'_app'); END $role$;"
   lines.append(line)
  sql='\n'.join(lines)+'\n'
 sql+='COMMIT;\n';folder=ROOT/'storage/framework/testing/acceptance-release-20261203';(folder/('migration-'+env+'.sql')).write_bytes(sql.encode())
 if env=='prod':(folder/'migration-copy.sql').write_bytes(sql.replace('clubunio_prod','__CLUBUNIO_REHEARSAL_DATABASE__').encode())
 print(json.dumps({'target':env,'migrations':names,'new_tables':len(tables),'historical_applications_converted':0}))
if __name__=='__main__':main()

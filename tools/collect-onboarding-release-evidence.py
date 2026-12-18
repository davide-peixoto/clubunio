"""Collect only nonpersonal release receipts and live safety flags."""
import json,pathlib,runpy,subprocess,urllib.parse
root=pathlib.Path(__file__).resolve().parents[1]
remote=runpy.run_path(str(root/'tools/onboarding-runtime-inspect.py'))['remote']
evidence={'date':'2026-12-04','emails_sent':0,'historical_accounts_created':0,'qa_tenants_changed':False,'environments':{}}
for env in ['dev','stage','prod']:
 dev=env=='dev';host='admin@svs-pi-server'if dev else'root@vps.clubunio.com'
 home='/root/clubunio-onboarding-20261204'if dev else'/root/clubunio-releases/registration-onboarding-20261204/'+env
 app='/var/www/svs-laravel/current'if dev else'/home/runcloud/webapps/ClubUnio'+env.capitalize()
 php='/usr/bin/php'if dev else'/RunCloud/Packages/php83rc/bin/php'
 code="from pathlib import Path;import json,subprocess;h=Path("+repr(home)+");data=json.loads((h/'applied.json').read_text());cfg=json.loads(subprocess.check_output(["+repr(php)+",'-r','$c=require $argv[1];echo json_encode([\"url\"=>$c[\"app\"][\"url\"],\"flags\"=>array_intersect_key($c[\"clubunio-registration-onboarding\"],array_flip([\"enabled\",\"send_enabled\",\"messages_enabled\",\"test_only\"]))]);',"+repr(app+'/bootstrap/cache/config.php')+"]));data['live_configuration']=cfg;print(json.dumps(data))"
 data=remote(host,code,dev);flags=data['live_configuration']['flags']
 assert flags=={'enabled':True,'send_enabled':False,'messages_enabled':False,'test_only':True}
 u=urllib.parse.urlsplit(data['live_configuration']['url']);assert u.scheme=='https'and not u.username
 origin=u.scheme+'://'+u.netloc
 checks={}
 for path in ['/up','/login','/application-status']:
  status=subprocess.check_output(['curl.exe','--max-time','20','-sS','-o','NUL','-w','%{http_code}',origin+path]).decode()
  assert status==('200'if path=='/up'else'302'),(env,path,status)
  checks[path]=int(status)
 data['live_configuration']['url']=origin;data['https']=checks;evidence['environments'][env]=data
code="from pathlib import Path;import json;h=Path('/root/clubunio-releases/registration-onboarding-20261204');g=json.loads((h/'gate-apply.json').read_text());p=json.loads(Path(g['private_proof']).read_text());print(json.dumps({'release':g,'proof':{k:p[k]for k in ['status','schema_sha256','backup_sha256','merge','repeat_writes','native_checks','source_commit','completed_utc','changed_tables'] if k in p}}))"
evidence['prod_gate']=remote('root@vps.clubunio.com',code)
path=root/'deploy/evidence/registration-process-promotion-20261204.json';path.write_text(json.dumps(evidence,indent=2)+'\n',encoding='utf-8')
print(json.dumps(evidence,indent=2))

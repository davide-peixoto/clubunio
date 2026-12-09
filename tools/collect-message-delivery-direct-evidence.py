"""Collect aggregate native read-only checks; no personal rows or real messages."""
import json,pathlib,runpy
ROOT=pathlib.Path(__file__).resolve().parents[1]
remote=runpy.run_path(str(ROOT/'tools/onboarding-runtime-inspect.py'))['remote']
evidence={}
for target in ['dev','stage','prod']:
 dev=target=='dev';host='admin@svs-pi-server'if dev else'root@vps.clubunio.com'
 code=r'''
import pathlib,json,subprocess
target=TARGET;dev=target=='dev';user='www-data'if dev else'clubunio-'+target
root=pathlib.Path('/var/www/svs-laravel/current').resolve()if dev else pathlib.Path('/home/runcloud/webapps/ClubUnio'+target.capitalize())
php='/usr/bin/php'if dev else'/RunCloud/Packages/php83rc/bin/php'
r=subprocess.run(['runuser','-u',user,'--',php,'tools/message-delivery-native-qa.php',str(root),target],cwd=root,capture_output=True);assert r.returncode==0,'Read-only messaging QA failed';qa=json.loads(r.stdout);assert not qa['failed']and qa['outbound']==0
files=sorted(pathlib.Path('/root/clubunio-releases').glob('message-delivery-direct-'+target+'-*/complete.json'),key=lambda p:p.stat().st_mtime,reverse=True);release=json.loads(files[0].read_text())
url='https://dev.clubunio.ch'if dev else'https://stage.clubunio.com'if target=='stage'else'https://app.clubunio.com'
health=int(subprocess.check_output(['curl','--silent','--output','/dev/null','--write-out','%{http_code}',url+'/up']));assert health==200
out={'release':release,'live_qa':qa,'https_health':health}
if target=='prod':
 p=json.loads(pathlib.Path('/root/clubunio-releases/message-delivery-direct-prod-20261204/gate-apply.json').read_text());proof=pathlib.Path(p['private_proof']);out['gate']=p;out['gate_proof']=json.loads(proof.read_text());assert not json.loads((proof.parent/'cleanup.json').read_text())['pending']
print(json.dumps(out))
'''.replace('TARGET',repr(target))
 evidence[target]=remote(host,code,dev,timeout=180)
out=ROOT/'deploy/evidence/message-delivery-direct-20261204';out.mkdir(parents=True,exist_ok=True)
(out/'live.json').write_text(json.dumps(evidence,indent=2)+'\n')
print(json.dumps({k:{'checks':v['live_qa']['checks'],'outbound':0,'health':v['https_health']}for k,v in evidence.items()}))

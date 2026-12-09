"""Prepare encrypted per-instance activation packets. Clear credentials stay in memory."""
import hashlib,json,pathlib,shlex,subprocess,uuid
ROOT=pathlib.Path(__file__).resolve().parents[1];OUT=ROOT/'storage/app/private/svs-ai-activation';OUT.mkdir(parents=True,exist_ok=True)
PHP=(ROOT/'tools/activate-svs-ai.php').read_bytes().replace(b'\r\n',b'\n');OWNER=(ROOT/'deploy/activate-svs-ai-owner.py').read_bytes().replace(b'\r\n',b'\n')
def sha(b):return hashlib.sha256(b).hexdigest()
def remote(env,code,data=None):
 host='admin@svs-pi-server' if env=='dev' else 'root@vps.clubunio.com'
 cmd=('sudo -n ' if env=='dev' else '')+'python3 -c '+shlex.quote(code)
 r=subprocess.run(['ssh','-o','BatchMode=yes',host,cmd],input=data if data is not None else b'',capture_output=True)
 if r.returncode:raise RuntimeError('Private remote operation failed on '+env)
 return r.stdout
def native(env,action,data=None):
 root='/var/www/svs-laravel/current' if env=='dev' else '/home/runcloud/webapps/ClubUnio'+env.capitalize()
 args=['runuser','-u','www-data' if env=='dev' else 'clubunio-'+env,'--','php' if env=='dev' else '/RunCloud/Packages/php83rc/bin/php','-r',PHP.decode().removeprefix('<?php').replace('clubora.','clubunio.'),action,env,'-']
 code='import subprocess,sys;r=subprocess.run('+repr(args)+',input=sys.stdin.buffer.read(),capture_output=True,cwd='+repr(root)+');sys.stdout.buffer.write(r.stdout if r.returncode==0 else b"{}");sys.exit(r.returncode)'
 return remote(env,code,data)
credentials=native('prod','export')
for env in ['dev','stage','prod']:
 packet=json.loads(native(env,'seal',credentials))
 home='/root/clubunio-releases/svs-ai-activation-20261203/'+env
 root='/var/www/svs-laravel/current' if env=='dev' else '/home/runcloud/webapps/ClubUnio'+env.capitalize()
 paths=['.env','bootstrap/cache/config.php','composer.lock','app/ClubUnio/Services/TenantAiConfiguration.php','app/ClubUnio/Services/ClubhouseMenuImages.php']
 code='import pathlib,json,hashlib;r=pathlib.Path('+repr(root)+');print(json.dumps({n:hashlib.sha256((r/n).read_bytes()).hexdigest() for n in '+repr(paths)+'}))'
 protected=json.loads(remote(env,code));manifest={'target':env,'packet':packet,'php_sha256':sha(PHP),'protected':protected}
 data=json.dumps(manifest).encode();pin=sha(data)
 bundle={'activate.php':PHP.hex(),'owner.py':OWNER.hex(),'manifest.json':data.hex()}
 code='import pathlib,os,json,sys;os.umask(0o077);p=pathlib.Path('+repr(home)+');p.mkdir(parents=True,exist_ok=False);[(p/n).write_bytes(bytes.fromhex(b)) for n,b in json.load(sys.stdin).items()]'
 remote(env,code,json.dumps(bundle).encode())
 command=['/usr/bin/python3',home+'/owner.py',env,'apply',home+'/manifest.json',pin]
 (OUT/('command-'+env+'.json')).write_text(json.dumps(command))
 print(json.dumps({'target':env,'command':command,'prepared':True}))
 if env=='prod':
  code='''import pathlib,json,hashlib
r=pathlib.Path('/root/clubunio-svs-production');runtime=json.loads((r/'runtime-files.json').read_text());app=pathlib.Path('/home/runcloud/webapps/ClubUnioProd')
assert all(hashlib.sha256((app/n).read_bytes()).hexdigest()==h for n,h in runtime.items())
snaps=[]
for p in (r/'runs').glob('*/source/manifest.json'):
 m=json.loads(p.read_text())
 if m.get('status')=='complete':snaps.append((m['completed_utc'],str(p.parent)))
print(json.dumps({'runtime':runtime,'snapshot':sorted(snaps)[-1][1],'gate':hashlib.sha256((r/'release-gate/prod-release-svs-gate.py').read_bytes()).hexdigest()}))'''
  baseline=json.loads(remote(env,code));assert baseline['gate']==sha((ROOT/'tools/prod-release-svs-gate.py').read_bytes())
  plan={'version':1,'release_id':uuid.uuid4().hex,'source_commit':subprocess.check_output(['git','rev-parse','HEAD'],cwd=ROOT).decode().strip(),'gate_sha256':baseline['gate'],'target':'clubunio_prod','direction':'phpmaker_prod_to_clubunio_prod','snapshot_dir':baseline['snapshot'],'migration_sql':None,'migration_live_sql':None,'expected_runtime':baseline['runtime'],'artifacts':{home+'/owner.py':sha(OWNER),home+'/activate.php':sha(PHP),home+'/manifest.json':pin},'commands':[command]}
  raw=json.dumps(plan,indent=2).encode();(OUT/'plan.json').write_bytes(raw)
  remote(env,'import pathlib,sys;pathlib.Path('+repr(home+'/plan.json')+').write_bytes(sys.stdin.buffer.read())',raw)
del credentials

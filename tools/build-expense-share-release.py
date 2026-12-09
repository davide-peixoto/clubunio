"""Prepare a committed expense-only native delta. No deployment or configuration activation."""
import base64, hashlib, json, pathlib, shlex, subprocess, tempfile, sys

ROOT = pathlib.Path(__file__).resolve().parents[1]
BASE = 'c1aca5f7'
WORK = ROOT / 'storage/framework/testing/expense-share-release-20261207'
sys.path.insert(0, str(ROOT / 'deploy'))
from expense_share_contract import NAMES, PROTECTED, build_ddl, migration_sql, native, validate_manifest, require

def digest(data): return hashlib.sha256(data).hexdigest()
def remote(host, code, dev):
 return subprocess.check_output(['ssh', '-T', '-o', 'BatchMode=yes', host, ('sudo -n ' if dev else '')+'python3 -c '+shlex.quote(code)])

def resolve_revisions(candidate, baseline=None):
 def commit(ref):
  return subprocess.check_output(['git','rev-parse','--verify','--end-of-options',ref+'^{commit}'],cwd=ROOT,text=True).strip()
 candidate=commit(candidate);baseline=commit(baseline or BASE)
 require(subprocess.run(['git','merge-base','--is-ancestor',baseline,candidate],cwd=ROOT,capture_output=True).returncode==0,'Release baseline must be an ancestor of candidate')
 return candidate,baseline

def main():
 import sys
 require(len(sys.argv) in [3,4],'Expected target, candidate commit and optional explicit native baseline')
 env, commit = sys.argv[1:3]; require(env in ['dev','stage','prod'],'Unknown release target')
 commit,baseline=resolve_revisions(commit,sys.argv[3] if len(sys.argv)==4 else None)
 dev = env=='dev'; host='admin@svs-pi-server' if dev else 'root@vps.clubunio.com'
 root='/var/www/svs-laravel/current' if dev else '/home/runcloud/webapps/ClubUnio'+env.capitalize()
 inventory=json.loads(remote(host, 'from pathlib import Path;import json,base64;r=Path('+repr(root)+');print(json.dumps({n:base64.b64encode((r/n).read_bytes()).decode()if(r/n).is_file()else None for n in '+repr(NAMES)+'}))',dev))
 WORK.mkdir(parents=True,exist_ok=True)
 files={}; before={}
 for name in NAMES:
  candidate=native(subprocess.check_output(['git','show',commit+':'+name],cwd=ROOT))
  old=base64.b64decode(inventory[name]) if inventory[name] is not None else None
  prior=subprocess.run(['git','show',baseline+':'+name],cwd=ROOT,capture_output=True)
  if prior.returncode:
   require(old is None or native(old)==candidate, 'Unexpected existing new file: '+name)
  else:
   require(old is not None, 'Missing existing native source: '+name)
   with tempfile.TemporaryDirectory() as temp:
    paths=[pathlib.Path(temp)/v for v in ['native','base','candidate']]
    for path,data in zip(paths,[native(old),native(prior.stdout),candidate]):path.write_bytes(data)
    merged=subprocess.run(['git','merge-file','--stdout',*[str(p) for p in paths]],capture_output=True)
    if merged.returncode:
     (WORK/(env+'-'+name.replace('/','_')+'.conflict')).write_bytes(merged.stdout)
     raise RuntimeError('Explicit native merge review required: '+name)
    candidate=merged.stdout
  files[name]=base64.b64encode(candidate).decode();before[name]=digest(old) if old is not None else None
 protected=json.loads(remote(host,'from pathlib import Path;import hashlib,json;r=Path('+repr(root)+');print(json.dumps({n:hashlib.sha256((r/n).read_bytes()).hexdigest()if(r/n).is_file()else None for n in '+repr(PROTECTED)+'}))',dev))
 migration=native(subprocess.check_output(['git','show',commit+':database/clubunio/2026_12_07_210000_expense_match_integrity.php'],cwd=ROOT))
 ddl=build_ddl(env,migration_sql(migration))
 payload={'target':env,'source_commit':commit,'source_base_commit':baseline,'before':before,'files':files,'protected_before':protected,'ddl':ddl,'ddl_sha256':digest(ddl.encode())}
 validate_manifest(payload,env)
 path=WORK/('payload-'+env+'.json');path.write_bytes(json.dumps(payload).encode())
 home='/tmp/clubunio-expense-share-release-20261207' if dev else '/root/clubunio-releases/expense-share-release-20261207'
 subprocess.run(['ssh',host,'umask 077 && mkdir -p '+home],check=True,capture_output=True)
 for src,dst in [(path,'payload-'+env+'.json'),(ROOT/'deploy/expense-share-install.py','install.py'),(ROOT/'deploy/expense-share-copy.py','copy.py'),(ROOT/'deploy/expense_share_contract.py','expense_share_contract.py')]:
  subprocess.run(['scp','-q',str(src),host+':'+home+'/'+dst],check=True,capture_output=True)
 command=['/usr/bin/python3',home+'/install.py',env,home+'/payload-'+env+'.json',digest(path.read_bytes())]
 (WORK/('command-'+env+'.json')).write_text(json.dumps(command))
 print(json.dumps({'prepared':True,'target':env,'source_commit':commit,'source_base_commit':baseline,'files':len(files),'ddl_sha256':payload['ddl_sha256']}))

if __name__=='__main__':main()

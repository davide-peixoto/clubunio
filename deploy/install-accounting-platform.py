"""Pinned accounting promotion. PROD mutations require a fresh SVS release ticket."""
import hashlib,io,json,os,pwd,socket,subprocess,sys,tarfile,time
from pathlib import Path

PHP='/RunCloud/Packages/php83rc/bin/php'
GATE='/root/clubunio-svs-production/release-gate/prod-release-svs-gate.py'
def sha(data):return hashlib.sha256(data).hexdigest()
def main():
 assert os.geteuid()==0 and socket.getfqdn()=='vps.clubunio.com'
 assert len(sys.argv)==4 and sys.argv[1] in ['stage','prod']
 target,manifest_name,pin=sys.argv[1:]
 if target=='prod':
  ticket=os.environ.get('CLUBUNIO_SVS_RELEASE_TICKET');assert ticket,'Fresh release wrapper ticket required'
  subprocess.run(['/usr/bin/python3',GATE,'authorize','--ticket',ticket,'--command-json',json.dumps(['/usr/bin/python3',str(Path(__file__).resolve()),*sys.argv[1:]])],check=True,capture_output=True)
 source=Path(manifest_name);assert not source.is_symlink() and source.resolve().is_relative_to(Path('/root/clubunio-releases'))
 assert sha(source.read_bytes())==pin
 m=json.loads(source.read_text());root=Path('/home/runcloud/webapps/ClubUnio'+target.capitalize());home=source.parent
 assert m['target']==target and m['root']==str(root) and str(root.resolve())==str(root)
 assert m['payment_activation'] is False and m['canonical_credentials_copied'] is False
 builder=home/'configure.php'
 assert builder.is_file() and not builder.is_symlink() and sha(builder.read_bytes())==m['configuration_builder_sha256']
 assert type(m['actor_id']) is int and m['actor_id']>0
 if m.get('migration_live_sql'):
  ddl=home/m['migration_live_sql']
  assert ddl.parent==home and not ddl.is_symlink() and sha(ddl.read_bytes())==m['migration_live_sha256'],'DDL bytes differ from prepared pin'
 assert not (home/'installed.json').exists() and not (home/'before.json').exists()
 user='clubunio-'+target;owner=pwd.getpwnam(user);os.umask(0o077)
 def run(args,data=None,runtime=False):
  r=subprocess.run((['runuser','-u',user,'--'] if runtime else [])+args,cwd=root,input=data,capture_output=True)
  if r.returncode:
   with (home/'errors-private.log').open('ab') as f:f.write(r.stdout+r.stderr+b'\n')
   raise RuntimeError('Accounting release command failed: '+Path(args[0]).name)
  return r.stdout
 def metadata(name):
  p=root/name;assert not p.is_symlink() and p.resolve().is_relative_to(root)
  if not p.is_file():return None
  s=p.stat();return {'sha256':sha(p.read_bytes()),'uid':s.st_uid,'gid':s.st_gid,'mode':s.st_mode&511,'acl':run(['getfacl','--absolute-names','--omit-header',str(p)]).decode()}
 def put(name,data,info):
  p=root/name;assert not p.is_symlink() and p.resolve().is_relative_to(root)
  parents=[];d=p.parent
  while not d.exists():parents.append(d);d=d.parent
  for d in reversed(parents):d.mkdir(mode=0o755);os.chown(d,owner.pw_uid,owner.pw_gid);os.chmod(d,0o755)
  tmp=p.with_name(p.name+'.accounting-next');assert not tmp.exists()
  try:
   tmp.write_bytes(data);os.chown(tmp,info['uid'],info['gid']);os.chmod(tmp,info['mode'])
   if info.get('acl'):run(['setfacl','--set-file=-',str(tmp)],info['acl'].encode())
   os.replace(tmp,p)
  finally:tmp.unlink(missing_ok=True)
 def default(name):return {'uid':owner.pw_uid,'gid':owner.pw_gid,'mode':0o644 if name.startswith(('public/css/','public/js/')) else 0o640}
 payload=home/'payload.tar.gz';assert sha(payload.read_bytes())==m['payload_sha256'];files={}
 with tarfile.open(payload) as tar:
  assert {x.name for x in tar.getmembers()}==set(m['files'])
  for member in tar.getmembers():
   assert member.isfile() and not member.name.startswith('/') and '..' not in Path(member.name).parts
   assert member.name.startswith(('app/ClubUnio/','app/Console/Commands/','bootstrap/','config/','routes/','resources/','lang/','public/css/','public/js/','tools/','database/clubunio/'))
   data=tar.extractfile(member).read();assert sha(data)==m['files'][member.name];files[member.name]=data
   old=metadata(member.name);expected=m['before'][member.name]
   assert old==({k:expected[k] for k in old} if old and expected else expected),'Native source/ACL changed: '+member.name
 before={};backup=io.BytesIO();protected=['.env','bootstrap/cache/config.php','bootstrap/cache/routes-v7.php']
 assert not (root/'storage/framework/down').exists()
 with tarfile.open(fileobj=backup,mode='w') as tar:
  for name in [*files,*protected]:
   before[name]=metadata(name)
   if before[name]:
    data=(root/name).read_bytes();entry=tarfile.TarInfo(name);entry.size=len(data);entry.mode=0o600;tar.addfile(entry,io.BytesIO(data))
 key=Path('/root/clubunio-backups/master.key');assert key.is_file() and not key.is_symlink()
 run(['openssl','enc','-aes-256-cbc','-salt','-pbkdf2','-iter','200000','-pass','file:'+str(key),'-out',str(home/'runtime-before.tar.enc')],backup.getvalue())
 (home/'before.json').write_text(json.dumps(before,indent=2));success=False
 try:
  run([PHP,'artisan','down'],runtime=True)
  # DDL is sealed and rehearsed by the outer PROD gate. Stage already has foundation tables.
  if m.get('migration_live_sql'):
   assert sha(ddl.read_bytes())==m['migration_live_sha256'],'DDL changed after preflight'
   run(['runuser','-u','postgres','--','psql','-X','-v','ON_ERROR_STOP=1','-d','clubunio_'+target],ddl.read_bytes())
  for name,data in files.items():
   put(name,data,before[name] or default(name))
   if name.endswith('.php'):run([PHP,'-l',str(root/name)])
  # First enable only management; ongoing legacy jobs still work during adoption.
  run([PHP,str(builder),str(root),'prepare',target])
  run([PHP,'artisan','route:cache'],runtime=True);run([PHP,'artisan','view:cache'],runtime=True)
  for name in protected:
   if before[name] and (root/name).is_file():
    info=before[name];os.chown(root/name,info['uid'],info['gid']);os.chmod(root/name,info['mode'])
    if info['acl']:run(['setfacl','--set-file=-',str(root/name)],info['acl'].encode())
  adoption=json.loads(run([PHP,'artisan','clubunio:accounting-integrations:adopt','--actor='+str(m['actor_id']),'--all','--reason=Automatic adoption during reviewed accounting framework release'],runtime=True))
  assert adoption.get('ok') is True,'Canonical connection adoption failed'
  run([PHP,str(builder),str(root),'activate',target])
  qa=json.loads(run([PHP,str(root/'tools/accounting-integration-native-qa.php'),str(root),target],runtime=True))
  assert qa['ok'] and qa['rollback'] and not qa['failed'] and qa['count']>=20
  for n,h in m['files'].items():assert metadata(n)['sha256']==h
  for n,info in before.items():
   if info and metadata(n):assert all(metadata(n)[k]==info[k] for k in ['uid','gid','mode','acl']),'Metadata not preserved: '+n
  run([PHP,'artisan','up'],runtime=True)
  result={'ok':True,'target':target,'source_commit':m['source_commit'],'files':len(files),'qa':qa,'adoption':adoption,'payment_activation':False,'credentials_copied':False,'http_smoke_pending':True}
  (home/'installed.json').write_text(json.dumps(result,indent=2));success=True;print(json.dumps({'ok':True,'target':target,'qa':qa['count'],'files':len(files)}))
 finally:
  if not success:
   raw=run(['openssl','enc','-d','-aes-256-cbc','-pbkdf2','-iter','200000','-pass','file:'+str(key),'-in',str(home/'runtime-before.tar.enc')])
   with tarfile.open(fileobj=io.BytesIO(raw)) as tar:original={x.name:tar.extractfile(x).read() for x in tar.getmembers()}
   for name,info in before.items():
    if info:put(name,original[name],info)
    else:(root/name).unlink(missing_ok=True)
   run([PHP,'artisan','view:clear'],runtime=True);run([PHP,'artisan','up'],runtime=True)
   restored=all(metadata(n)==info for n,info in before.items())
   # Canonical credential rows and transfer history never enter rollback images.
   (home/'rolled-back.json').write_text(json.dumps({'ok':restored,'source_restored':restored,'canonical_tokens_restored':False,'additive_tables_retained':True}))
   assert restored
if __name__=='__main__':main()

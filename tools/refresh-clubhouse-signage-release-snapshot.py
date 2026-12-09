"""Transport an existing authorized read-only export; no import or provider job."""
import hashlib,json,pathlib,shlex,subprocess,tarfile,uuid
root=pathlib.Path(__file__).resolve().parents[1];out=root/'storage/app/private/clubhouse-signage-promotion'
source=out/'export/source';manifest=json.loads((source/'manifest.json').read_text())
assert manifest['status']=='complete' and manifest['source']=='db_acdf8d_mysvs'
archive=out/'fresh-source.tar.gz'
with tarfile.open(archive,'w:gz') as tar:tar.add(source,arcname='source')
run=uuid.uuid4().hex;remote='/root/clubunio-svs-production/runs/'+run
code='import pathlib; p=pathlib.Path('+repr(remote)+'); p.mkdir(mode=0o700)'
subprocess.run(['ssh','root@vps.clubunio.com','python3 -c '+shlex.quote(code)],check=True)
subprocess.run(['scp','-q',str(archive),'root@vps.clubunio.com:'+remote+'/source.tar.gz'],check=True)
code='''import pathlib,tarfile,hashlib
p=pathlib.Path(REMOTE)
assert hashlib.sha256((p/'source.tar.gz').read_bytes()).hexdigest()==PIN
with tarfile.open(p/'source.tar.gz') as tar:
 assert all(not pathlib.PurePosixPath(m.name).is_absolute() and '..' not in pathlib.PurePosixPath(m.name).parts and m.name.split('/')[0]=='source' for m in tar)
 tar.extractall(p,filter='data')
for f in (p/'source').iterdir(): f.chmod(0o600)
(p/'source').chmod(0o700)
'''.replace('REMOTE',repr(remote)).replace('PIN',repr(hashlib.sha256(archive.read_bytes()).hexdigest()))
subprocess.run(['ssh','root@vps.clubunio.com','python3 -c '+shlex.quote(code)],check=True)
plan=json.loads((out/'plan.json').read_text(encoding='utf-8'));plan['snapshot_dir']=remote+'/source'
(out/'plan.json').write_text(json.dumps(plan,indent=2),encoding='utf-8')
subprocess.run(['scp','-q',str(out/'plan.json'),'root@vps.clubunio.com:/root/clubunio-releases/clubhouse-signage-20261203/plan.json'],check=True)
print(json.dumps({'source':'db_acdf8d_mysvs','snapshot_dir':remote+'/source','completed_utc':manifest['completed_utc'],'target_imported':False}))

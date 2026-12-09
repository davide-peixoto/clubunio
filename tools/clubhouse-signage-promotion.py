"""Prepare Stage/PROD signage deltas and a code-only PROD gate plan; never deploy."""
import base64,hashlib,json,pathlib,runpy,shlex,subprocess,sys,tempfile,uuid
ROOT=pathlib.Path(__file__).resolve().parents[1]
OUT=ROOT/'storage/app/private/clubhouse-signage-promotion'
COMMON=[n for n in runpy.run_path(str(ROOT/'tools/package-clubhouse-signage-dev.py'))['FILES'] if not n.startswith('tools/') and not n.startswith('public/images/clubhouse/')]
QA='tools/clubhouse-signage-promotion-qa.php'
def sha(b):return hashlib.sha256(b).hexdigest()
def git(*args):return subprocess.check_output(['git','-C',str(ROOT),*args])
def remote(code):return subprocess.check_output(['ssh','-o','BatchMode=yes','root@vps.clubunio.com','python3 -c '+shlex.quote(code)])
def norm(data,n):return data if n.endswith('.png') else data.replace(b'\r\n',b'\n').replace(b'clubora.',b'clubunio.')
def main():
    global OUT
    env=sys.argv[1];assert env in ['stage','prod'];images='--menu-images' in sys.argv
    if images: OUT=OUT/'images'
    OUT.mkdir(parents=True,exist_ok=True)
    names=COMMON+[QA]+(['public/images/clubhouse/demo-bratwurst.png'] if env=='stage' else [])
    if images:
        names=['app/ClubUnio/Services/ClubhouseMenuImages.php','app/ClubUnio/Http/ClubhouseMenuImageController.php',
            'app/ClubUnio/Services/ClubhouseMenuContent.php','app/ClubUnio/Services/ClubhouseMenus.php','app/ClubUnio/Services/ClubhouseMenuImports.php',
            'app/ClubUnio/Services/ClubhouseSignage.php','app/Livewire/ClubUnio/ClubhouseWorkspace.php','resources/views/clubunio/clubhouse/workspace.blade.php',
            'routes/clubunio-clubhouse.php','lang/de/clubhouse_images.php','lang/en/clubhouse_images.php','tools/clubhouse-menu-image-promotion-qa.php',QA]
    revision=git('rev-parse','HEAD').decode().strip();assert not git('status','--porcelain','--',*names).strip()
    code='''import pathlib,json,base64,hashlib
r=pathlib.Path(ROOT)
def sha(p):return hashlib.sha256(p.read_bytes()).hexdigest() if p.is_file() else None
out={'files':{n:base64.b64encode((r/n).read_bytes()).decode() if (r/n).is_file() else None for n in NAMES},'protected':{n:sha(r/n) for n in ['.env','.env.postgresql.local','bootstrap/cache/config.php','composer.lock']}}
home=pathlib.Path('/root/clubunio-svs-production')
out['runtime']=json.loads((home/'runtime-files.json').read_text())
out['mismatches']=[n for n,h in out['runtime'].items() if sha(pathlib.Path('/home/runcloud/webapps/ClubUnioProd')/n)!=h]
out['gate_sha256']=sha(home/'release-gate/prod-release-svs-gate.py')
snaps=[]
for p in (home/'runs').glob('*/source/manifest.json'):
 m=json.loads(p.read_text())
 if m.get('status')=='complete':snaps.append({'dir':str(p.parent),'completed':m.get('completed_utc'),'source':m.get('source')})
out['snapshots']=sorted(snaps,key=lambda s:s['completed'],reverse=True)[:3]
print(json.dumps(out))
'''.replace('ROOT',repr('/home/runcloud/webapps/ClubUnio'+env.capitalize())).replace('NAMES',repr(names))
    native=json.loads(remote(code));files={};before={}
    for name in names:
        proposed=norm(git('show',revision+':'+name),name);encoded=native['files'][name]
        actual=base64.b64decode(encoded) if encoded is not None else None
        before[name]=sha(actual) if actual is not None else None
        if actual is not None and norm(actual,name)!=proposed:
            # Apply only the feature delta against the parent of its first commit.
            base=subprocess.run(['git','-C',str(ROOT),'show',('9351dd50^:' if images else 'a2235420^:')+name],capture_output=True)
            assert base.returncode==0,'Unexpected existing new source '+name
            with tempfile.TemporaryDirectory() as d:
                paths=[pathlib.Path(d)/s for s in ['native','base','feature']]
                for p,b in zip(paths,[norm(actual,name),norm(base.stdout,name),proposed]):p.write_bytes(b)
                merged=subprocess.run(['git','merge-file','--stdout',*map(str,paths)],capture_output=True)
                if merged.returncode:
                    (OUT/(env+'-'+name.replace('/','_')+'.conflict')).write_bytes(merged.stdout)
                    raise RuntimeError('Review native conflict: '+name)
                proposed=merged.stdout
        files[name]=base64.b64encode(proposed).decode()
    payload={'target':env,'feature':'menu-images' if images else 'signage','source_commit':revision,'files':files,'before':before,'protected':native['protected']}
    target=OUT/('payload-'+env+'.json');target.write_text(json.dumps(payload),encoding='utf-8')
    home='/root/clubunio-releases/'+('clubhouse-menu-images-20261203' if images else 'clubhouse-signage-20261203')
    remote("import pathlib;pathlib.Path("+repr(home)+").mkdir(mode=0o700,exist_ok=True)")
    owner=ROOT/'deploy/promote-clubhouse-signage-20261203.py'
    for local,name in [(target,'payload-'+env+'.json'),(owner,'owner.py')]:subprocess.run(['scp','-q',str(local),'root@vps.clubunio.com:'+home+'/'+name],check=True)
    command=['/usr/bin/python3',home+'/owner.py',env,home+'/payload-'+env+'.json',sha(target.read_bytes())]
    (OUT/('command-'+env+'.json')).write_text(json.dumps(command))
    if env=='prod':
        assert not native['mismatches'],'Unapproved baseline runtime'
        assert native['gate_sha256']==sha((ROOT/'tools/prod-release-svs-gate.py').read_bytes())
        assert not set(files)&set(native['runtime']),'Importer runtime delta needs separate review'
        plan={'version':1,'release_id':uuid.uuid4().hex,'source_commit':revision,'gate_sha256':native['gate_sha256'],
            'target':'clubunio_prod','direction':'phpmaker_prod_to_clubunio_prod','snapshot_dir':native['snapshots'][0]['dir'],
            'migration_sql':None,'migration_live_sql':None,'expected_runtime':native['runtime'],
            'artifacts':{home+'/owner.py':sha(owner.read_bytes()),home+'/payload-prod.json':sha(target.read_bytes())},'commands':[command]}
        (OUT/'plan.json').write_text(json.dumps(plan,indent=2),encoding='utf-8')
        subprocess.run(['scp','-q',str(OUT/'plan.json'),'root@vps.clubunio.com:'+home+'/plan.json'],check=True)
    (OUT/('baseline-'+env+'.json')).write_text(json.dumps(native),encoding='utf-8')
    print(json.dumps({'target':env,'files':len(files),'command':command,'snapshots':native['snapshots'],'runtime_mismatches':native['mismatches']}))
if __name__=='__main__':main()

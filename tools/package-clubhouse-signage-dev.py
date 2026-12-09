"""Build a pinned, DEV-only file delta from committed source; preserve native edits."""
import base64, hashlib, json, pathlib, shlex, subprocess, tempfile, sys

ROOT=pathlib.Path(__file__).resolve().parents[1]
FILES='''app/ClubUnio/Services/ClubhouseSignage.php
app/ClubUnio/Services/ClubhouseMenus.php
app/ClubUnio/Services/ClubhouseMenuContent.php
app/ClubUnio/Services/SignageService.php
app/ClubUnio/Http/PublicWebController.php
app/ClubUnio/Pages/SignagePreview.php
app/Livewire/ClubUnio/ClubhouseWorkspace.php
resources/views/clubunio/signage-preview.blade.php
resources/views/clubunio/clubhouse/workspace.blade.php
resources/views/clubunio/clubhouse/signage-board.blade.php
resources/views/clubunio/public/clubhouse-signage.blade.php
public/css/clubunio-clubhouse-signage.css
public/js/clubunio-clubhouse-signage.js
public/images/clubhouse/demo-bratwurst.png
lang/de/clubhouse_signage.php
lang/en/clubhouse_signage.php
tools/clubhouse-signage-native-qa.php
tools/prepare-clubhouse-signage-demo.php'''.splitlines()
def git(*args):return subprocess.check_output(['git','-C',str(ROOT),*args])
def ssh(command):return subprocess.check_output(['ssh','-o','BatchMode=yes','admin@svs-pi-server',command])
def digest(b):return hashlib.sha256(b).hexdigest()
def normalize(data,path):
    if path.endswith('.php'):data=data.replace(b'clubora.',b'clubunio.')
    return data.replace(b'\r\n',b'\n') if not path.endswith('.png') else data
def main():
    global FILES
    if '--menu-images' in sys.argv:
        FILES=['app/ClubUnio/Services/ClubhouseMenuImages.php','app/ClubUnio/Http/ClubhouseMenuImageController.php',
            'app/ClubUnio/Services/ClubhouseMenuContent.php','app/ClubUnio/Services/ClubhouseMenus.php','app/ClubUnio/Services/ClubhouseMenuImports.php',
            'app/ClubUnio/Services/ClubhouseSignage.php','app/Livewire/ClubUnio/ClubhouseWorkspace.php','resources/views/clubunio/clubhouse/workspace.blade.php',
            'routes/clubunio-clubhouse.php','lang/de/clubhouse_images.php','lang/en/clubhouse_images.php','tools/clubhouse-menu-image-native-qa.php']
    revision=git('rev-parse','HEAD').decode().strip()
    assert not git('status','--porcelain','--',*FILES).strip(),'Commit reviewed runtime files first'
    read='import pathlib,json,base64,hashlib; r=pathlib.Path("/var/www/svs-laravel/current").resolve(); names='+repr(FILES)+'; print(json.dumps({"root":str(r),"files":{n:base64.b64encode((r/n).read_bytes()).decode() if (r/n).is_file() else None for n in names},"protected":{n:hashlib.sha256((r/n).read_bytes()).hexdigest() for n in [".env","bootstrap/cache/config.php","composer.lock"]}}))'
    native=json.loads(ssh('sudo -n python3 -c '+shlex.quote(read)))
    out=ROOT/'storage/app/private/clubhouse-signage-release';out.mkdir(parents=True,exist_ok=True)
    if '--verify' in sys.argv:
        installed=json.loads((out/'source.json').read_text(encoding='utf-8'))
        assert native['root']==installed['root'] and native['protected']==installed['protected']
        assert native['files']==installed['files'],'Installed source differs from reviewed payload'
        print(json.dumps({'verified_files':len(FILES),'configuration_unchanged':True,'root':native['root']}));return
    payload={};before={};sources={}
    for name in FILES:
        proposed=normalize(git('show',revision+':'+name),name)
        encoded=native['files'][name]
        original=base64.b64decode(encoded) if encoded is not None else None
        before[name]=digest(original) if original is not None else None
        if original is not None and original!=proposed:
            base=None
            for commit in git('log','--all','--format=%H','--',name).decode().splitlines():
                previous=subprocess.run(['git','-C',str(ROOT),'show',commit+':'+name],capture_output=True)
                if previous.returncode==0 and normalize(previous.stdout,name)==normalize(original,name):base=normalize(previous.stdout,name);sources[name]=commit;break
            if base is None:
                # Native-only changes may differ from the known parent; three-way merge never discards them.
                previous=subprocess.run(['git','-C',str(ROOT),'show',revision+'^:'+name],capture_output=True)
                assert previous.returncode==0,'Unknown existing new file: '+name
                base=normalize(previous.stdout,name)
            with tempfile.TemporaryDirectory() as tmp:
                paths=[pathlib.Path(tmp)/n for n in ['native','base','proposed']]
                for p,data in zip(paths,[normalize(original,name),base,proposed]):p.write_bytes(data)
                merged=subprocess.run(['git','merge-file','--stdout',*[str(p) for p in paths]],capture_output=True)
                assert merged.returncode==0,'Review native merge conflict: '+name
                proposed=merged.stdout
        payload[name]=base64.b64encode(proposed).decode()
    manifest={'target':'dev','revision':revision,'root':native['root'],'before':before,'protected':native['protected'],'files':payload,'sources':sources}
    target=out/'source.json';target.write_text(json.dumps(manifest),encoding='utf-8')
    print(json.dumps({'manifest':str(target),'sha256':digest(target.read_bytes()),'files':len(FILES),'root':native['root']}))
if __name__=='__main__':main()

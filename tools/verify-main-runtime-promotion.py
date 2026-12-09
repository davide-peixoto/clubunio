"""Read-only HTTPS and exact deployed-file checks; never submit a registration."""
import concurrent.futures,hashlib,json,runpy,sys,threading,time,urllib.request,urllib.error
from pathlib import Path
ROOT=Path(__file__).resolve().parents[1]
remote=runpy.run_path(str(ROOT/'tools/main-runtime-promotion.py'))['remote']
class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self,*args,**kwargs):return None
def main():
    env=sys.argv[1];assert env in ['dev','stage','prod']
    host='admin@svs-pi-server' if env=='dev' else 'root@vps.clubunio.com'
    home='/root/clubunio-releases/main-'+env+'-20261209'
    images={}
    for filename in ['CLUBUNIO-WIKI-IMAGES-MANIFEST.json','CLUBUNIO-WIKI-EXTENSION-20261203-MANIFEST.json']:
        for item in json.loads((ROOT/'deploy'/filename).read_text())['assets']:
            assert item['path'].endswith('.png') and '..' not in item['path']
            images[item['path']]=item['sha256']
    code='''from pathlib import Path
import hashlib,json,subprocess
h=Path(HOME);m=json.loads((h/'payload.json').read_text());r=Path('/var/www/svs-laravel/current').resolve() if m['target']=='dev' else Path('/home/runcloud/webapps/ClubUnio'+m['target'].capitalize())
s=lambda p:hashlib.sha256(p.read_bytes()).hexdigest() if p.is_file() else None
assert all(s(r/n)==v for n,v in m['hashes'].items()),'Deployed source mismatch'
assert all(s(r/n)==v for n,v in m['protected'].items() if n!='bootstrap/cache/config.php'),'Protected configuration mismatch'
assert not (r/'storage/framework/down').exists()
assert not (r/'public/hot').exists(),'Development asset server marker must not override the deployed build'
user='www-data' if m['target']=='dev' else 'clubunio-'+m['target'];php='/usr/bin/php' if m['target']=='dev' else '/RunCloud/Packages/php83rc/bin/php'
visible=subprocess.run(['runuser','-u',user,'--','python3','-c','import json,os,sys;assert all(os.path.isfile(p) for p in json.load(sys.stdin))'],input=json.dumps([str(r/'public/support-media'/p)for p in HELP_PATHS]).encode(),capture_output=True)
assert visible.returncode==0,'Application cannot resolve its approved help images'
check=subprocess.run(['runuser','-u',user,'--',php,str(r/'tools/check-translations.php')],capture_output=True,cwd=r)
(h/'post-translations-private.log').write_bytes(check.stdout+check.stderr)
assert check.returncode==0,'Live translation validation failed'
print(json.dumps({'target':m['target'],'source_commit':m['source_commit'],'source_files_verified':len(m['hashes']),'configuration_files_verified':len(m['protected'])-1,'translations_passed_as_app_user':True,'origin':m['origin'],'tenant_id':m['tenant_id']}))
'''.replace('HOME',repr(home)).replace('HELP_PATHS',repr(list(images)))
    proof=remote(host,code,sudo=env=='dev');origin=proof.pop('origin');club=proof.pop('tenant_id')
    opener=urllib.request.build_opener(NoRedirect)
    def get(url,headers=None):
        try:return opener.open(urllib.request.Request(url,headers=headers or {}),timeout=30)
        except urllib.error.HTTPError as e:return e
    checks=[]
    for path,status in [('/up',[200]),('/login',[200,302]),('/api/v1/website/organisation',[401])]:
        with get(origin+path) as r:assert r.code in status,(path,r.code);checks.append({'path':path,'status':r.code})
    for path in ['/css/clubunio-relaunch.css','/js/clubunio-marketing.js',
                 '/images/marketing/2026-11-24/de/members.jpg','/images/marketing/2026-11-24/en/members.jpg']:
        with get(origin+path) as r:
            assert r.code==200 and r.read(1),(path,r.code)
            checks.append({'asset':path,'status':r.code})
    with get(origin+'/build/manifest.json') as r:
        assert r.code==200;manifest=json.load(r)
    assert all(n in manifest for n in ['resources/css/app.css','resources/js/app.js','resources/js/social-studio.js','resources/js/social-studio-canvas.js'])
    compiled={entry['file'] for entry in manifest.values()}
    compiled.update(path for entry in manifest.values() for path in entry.get('css',[]))
    for asset in sorted(compiled):
        assert asset.startswith('assets/') and '..' not in asset
        with get(origin+'/build/'+asset) as r:
            assert r.code==200 and r.read(1),(asset,r.code)
        checks.append({'vite_asset':asset,'status':200})
    for locale in ['de','en']:
        with get(origin+'/vereinslogin/oidc/callback',{'Accept-Language':locale}) as r:
            assert r.code==302;target=r.headers['Location']
            assert target.startswith(origin+'/app/registration/return?') and 'club='+str(club) in target and 'locale='+locale in target
        with get(target) as r:
            html=r.read().decode();assert r.code==200 and '://registration?origin=' in html and 'nonce=' in html
            assert 'no-store' in r.headers['Cache-Control'] and r.headers['Referrer-Policy']=='no-referrer'
            assert ('ClubUnio öffnen' if locale=='de' else 'Open ClubUnio') in html
        with get(target+'&next=https%3A%2F%2Fevil.invalid') as r:assert r.code==403
        checks.append({'locale':locale,'callback':302,'signed_app_return':200,'tampered_signature':403})
    pace=threading.Lock();next_request=[0.0]
    def verify_image(item):
        path,expected=item
        for attempt in range(4):
            with pace:
                time.sleep(max(0,next_request[0]-time.monotonic()));next_request[0]=time.monotonic()+0.6
            try:
                with urllib.request.urlopen(origin+'/support-media/'+path,timeout=30) as r:
                    assert r.status==200 and hashlib.sha256(r.read()).hexdigest()==expected,path
                return 1
            except urllib.error.HTTPError as error:
                if error.code!=429 or attempt==3:raise
                delay=error.headers.get('Retry-After','15')
                time.sleep(min(60,max(1,int(delay) if delay.isdigit() else 15)))
    with concurrent.futures.ThreadPoolExecutor(max_workers=2) as pool:
        proof['help_image_hashes_verified_over_https']=sum(pool.map(verify_image,images.items()))
    proof.update(http_checks=checks,read_only=True)
    out=ROOT/'deploy/evidence/main-promotion-20261209';out.mkdir(parents=True,exist_ok=True)
    (out/(env+'-post-release.json')).write_text(json.dumps(proof,indent=2)+'\n')
    print(json.dumps(proof,indent=2))
if __name__=='__main__':main()
